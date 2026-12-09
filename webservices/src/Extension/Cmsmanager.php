<?php
declare(strict_types=1);

namespace Cmsmanager\Plugin\Webservices\Cmsmanager\Extension;

use Cmsmanager\Component\Cmsmanager\Administrator\Service\Inventory;
use Cmsmanager\Component\Cmsmanager\Administrator\Service\Settings;
use Joomla\CMS\Application\ApiApplication;
use Joomla\CMS\Event\Application\AfterApiRouteEvent;
use Joomla\CMS\Event\Application\BeforeApiRouteEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;
use Joomla\Router\Route;
use function CMSManager\ConnectorV1\acquireStatusSlot;
use function CMSManager\ConnectorV1\authorize;
use function CMSManager\ConnectorV1\rateError;

defined('_JEXEC') || exit;

final class Cmsmanager extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['onBeforeApiRoute' => 'registerRoute', 'onAfterApiRoute' => 'respondToRoute'];
    }

    public function registerRoute(BeforeApiRouteEvent $event): void
    {
        if (!class_exists(Settings::class)) {
            return;
        }
        $event->getRouter()->addRoutes([
            new Route(['GET'], Settings::ROUTE, 'status.read', [], [
                'component' => 'com_cmsmanager', 'public' => true,
                'format' => ['application/json'], 'cmsmanager_connector' => true,
            ]),
        ]);
    }

    public function respondToRoute(AfterApiRouteEvent $event): void
    {
        $app = $this->getApplication();
        // The marker is attached to the matched router definition, never taken from request input.
        if (!$app instanceof ApiApplication || $app->getActiveRoute()->get('vars.cmsmanager_connector') !== true) {
            return;
        }
        $status = 503;
        $body = ['code' => 'connector_unavailable', 'message' => 'The connector is unavailable.', 'data' => ['status' => $status]];
        $slot = null;
        try {
            $server = $app->getInput()->server;
            $forwarded = strtolower((string) $server->get('HTTP_X_FORWARDED_PROTO', '', 'raw'));
            // Only a configured proxy may report the public scheme. It must replace the incoming header.
            $behindProxy = in_array($app->get('behind_loadbalancer', 0), [1, '1', true], true);
            $https = $behindProxy && $forwarded !== ''
                ? $forwarded === 'https'
                : in_array(strtolower($server->getString('HTTPS', '')), ['on', '1'], true)
                    || strtolower($server->getString('REQUEST_SCHEME', '')) === 'https';
            $settings = $https ? Settings::read() : [];
            $secret = (string) $app->get('secret');
            [$result, $code, $message] = authorize(
                $https, ($settings['enabled'] ?? '0') === '1',
                (string) ($settings['hash'] ?? ''),
                (string) ($server->get('HTTP_AUTHORIZATION', '', 'raw') ?: $server->get('REDIRECT_HTTP_AUTHORIZATION', '', 'raw')),
                $secret, (string) $server->getString('REMOTE_ADDR', '')
            );
            if ($result === 200) {
                $slot = acquireStatusSlot($secret);
                if (!is_resource($slot)) {
                    [$result, $code, $message] = rateError($slot);
                }
            }
            if ($result === 200) {
                $now = time();
                $inventory = new Inventory(Factory::getContainer()->get(DatabaseInterface::class));
                $body = $inventory->status($now);
                if ((int) ($settings['last_access'] ?? 0) < $now - 60) {
                    Settings::set('last_access', (string) $now);
                }
            } else {
                $body = ['code' => $code, 'message' => $message, 'data' => ['status' => $result]];
            }
            $status = $result;
        } catch (\Throwable $e) {
            // Keep CMS internals and credentials out of the public response.
            $body = ['code' => 'connector_unavailable', 'message' => 'The connector is unavailable.', 'data' => ['status' => $status]];
        } finally {
            if (is_resource($slot)) {
                fclose($slot);
            }
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        if ($status === 429) {
            header('Retry-After: 60');
        }
        echo json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $app->close();
    }
}
