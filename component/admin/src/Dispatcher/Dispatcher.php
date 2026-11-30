<?php
declare(strict_types=1);

namespace Cmsmanager\Component\Cmsmanager\Administrator\Dispatcher;

use Cmsmanager\Component\Cmsmanager\Administrator\Service\Settings;
use Joomla\CMS\Dispatcher\ComponentDispatcher;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use function CMSManager\ConnectorV1\newToken;
use function CMSManager\ConnectorV1\tokenHash;
use function CMSManager\ConnectorV1\utc;

defined('_JEXEC') || exit;

final class Dispatcher extends ComponentDispatcher
{
    public function dispatch(): void
    {
        if (!$this->app->getIdentity()->authorise('core.manage', 'com_cmsmanager')) {
            throw new \RuntimeException('Keine Berechtigung.', 403);
        }
        $this->app->setHeader('Cache-Control', 'no-store, private', true);
        // Joomla can invoke the component before its template is rendered.
        $this->app->getDocument()->setTitle('CMSManager Connector');
        $plain = null;
        if ($this->app->getInput()->getMethod() === 'POST') {
            if (!Session::checkToken('post')) {
                throw new \RuntimeException('Ungültige Anfrage.', 403);
            }
            $action = $this->app->getInput()->post->getCmd('cmsmanager_action');
            switch ($action) {
                case 'rotate':
                    $plain = newToken();
                    Settings::set('hash', tokenHash($plain));
                    break;
                case 'revoke':
                    Settings::set('hash', '');
                    break;
                case 'enable':
                case 'disable':
                    Settings::set('enabled', $action === 'enable' ? '1' : '0');
                    break;
                default:
                    throw new \RuntimeException('Unbekannte Aktion.', 400);
            }
        }
        $settings = Settings::read();
        $enabled = ($settings['enabled'] ?? '0') === '1';
        $endpoint = new Uri(Uri::root() . 'api/index.php/' . Settings::ROUTE);
        $endpoint->setScheme('https');
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        ?>
        <h1>CMSManager Connector</h1>
        <p>Connector <?= $escape(Settings::VERSION) ?> · API v1 · <?= $enabled ? 'Aktiv' : 'Deaktiviert' ?></p>
        <p>Endpunkt <code><?= $escape((string) $endpoint) ?></code></p>
        <p>Letzter erfolgreicher Zugriff <code><?= $escape(utc((int) ($settings['last_access'] ?? 0)) ?? 'Keiner') ?></code></p>
        <?php if ($plain !== null) : ?>
            <p>Dieses Token wird einmal angezeigt. Kopiere es nach CMSManager.</p>
            <p><code><?= $escape($plain) ?></code></p>
        <?php endif; ?>
        <form method="post" action="index.php?option=com_cmsmanager">
            <?= HTMLHelper::_('form.token') ?>
            <button type="submit" class="btn btn-primary" name="cmsmanager_action" value="rotate"><?= empty($settings['hash']) ? 'Token erzeugen' : 'Token ersetzen' ?></button>
            <?php if (!empty($settings['hash'])) : ?>
                <button type="submit" class="btn btn-secondary" name="cmsmanager_action" value="revoke">Token widerrufen</button>
            <?php endif; ?>
            <button type="submit" class="btn btn-secondary" name="cmsmanager_action" value="<?= $enabled ? 'disable' : 'enable' ?>"><?= $enabled ? 'Deaktivieren' : 'Aktivieren' ?></button>
        </form>
        <?php
    }
}
