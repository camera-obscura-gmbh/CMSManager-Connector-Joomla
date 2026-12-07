<?php
declare(strict_types=1);

namespace Cmsmanager\Component\Cmsmanager\Administrator\Service;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use function CMSManager\ConnectorV1\newToken;
use function CMSManager\ConnectorV1\tokenHash;

defined('_JEXEC') || exit;
require_once JPATH_ADMINISTRATOR . '/components/com_cmsmanager/connector-v1.php';

final class Settings
{
    public const VERSION = '1.1.0';
    public const ROUTE = 'v1/cmsmanager/status';

    public static function read(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)->select($db->quoteName(['setting', 'value']))
            ->from($db->quoteName('#__cmsmanager_connector'));
        $db->setQuery($query);
        $settings = [];
        foreach ($db->loadAssocList() as $row) {
            $settings[$row['setting']] = $row['value'];
        }
        return $settings;
    }

    public static function set(string $key, string $value): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)->update($db->quoteName('#__cmsmanager_connector'))
            ->set($db->quoteName('value') . ' = :value')->bind(':value', $value)
            ->where($db->quoteName('setting') . ' = :setting')->bind(':setting', $key);
        $db->setQuery($query)->execute();
    }

    public static function rotateToken(): string
    {
        $token = newToken();
        self::set('hash', tokenHash($token));
        return $token;
    }
}
