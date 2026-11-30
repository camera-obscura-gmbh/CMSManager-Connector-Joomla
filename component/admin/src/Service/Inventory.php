<?php
declare(strict_types=1);

namespace Cmsmanager\Component\Cmsmanager\Administrator\Service;

use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;
use function CMSManager\ConnectorV1\plainText;
use function CMSManager\ConnectorV1\utc;

defined('_JEXEC') || exit;

final class Inventory
{
    public function __construct(private DatabaseInterface $db)
    {
    }

    private function rows(string $table, array $columns): array
    {
        $query = $this->db->getQuery(true)->select($this->db->quoteName($columns))->from($this->db->quoteName($table));
        return $this->db->setQuery($query)->loadAssocList();
    }

    private static function update(?string $installed, array $candidates): array
    {
        $latest = null;
        foreach ($candidates as $candidate) {
            if ($installed !== null && version_compare($candidate, $installed, '>')
                && ($latest === null || version_compare($candidate, $latest, '>'))) {
                $latest = $candidate;
            }
        }
        // Joomla's updates table records offers. Absence does not establish a negative result.
        return [$latest, $latest !== null ? true : null];
    }

    public function status(int $now): array
    {
        $rows = $this->rows('#__extensions', ['extension_id', 'type', 'element', 'folder', 'client_id', 'name', 'manifest_cache', 'enabled']);
        $updates = [];
        foreach ($this->rows('#__updates', ['extension_id', 'version']) as $row) {
            if (($version = plainText($row['version'])) !== null) {
                $updates[(int) $row['extension_id']][] = $version;
            }
        }
        $siteTimes = [];
        foreach ($this->rows('#__update_sites', ['update_site_id', 'last_check_timestamp', 'enabled']) as $row) {
            if ((int) $row['enabled'] === 1) {
                $siteTimes[(int) $row['update_site_id']] = (int) $row['last_check_timestamp'];
            }
        }
        $extensionTimes = [];
        foreach ($this->rows('#__update_sites_extensions', ['extension_id', 'update_site_id']) as $row) {
            $id = (int) $row['extension_id'];
            $extensionTimes[$id] = max($extensionTimes[$id] ?? 0, $siteTimes[(int) $row['update_site_id']] ?? 0);
        }
        $publishedModules = [];
        foreach ($this->rows('#__modules', ['module', 'client_id', 'published']) as $row) {
            if ((int) $row['published'] === 1) {
                $publishedModules[$row['client_id'] . ':' . $row['module']] = true;
            }
        }
        $usedStyles = [];
        foreach ($this->rows('#__menu', ['template_style_id', 'published']) as $row) {
            if ((int) $row['published'] === 1) {
                $usedStyles[(int) $row['template_style_id']] = true;
            }
        }
        $activeTemplates = [];
        foreach ($this->rows('#__template_styles', ['id', 'template', 'client_id', 'home']) as $row) {
            if (!in_array((string) $row['home'], ['0', ''], true) || isset($usedStyles[(int) $row['id']])) {
                $activeTemplates[$row['client_id'] . ':' . $row['template']] = true;
            }
        }
        $version = (new Version())->getShortVersion();
        $core = [null, null];
        $coreTime = $extensionTime = $templateTime = 0;
        $extensions = [];
        foreach ($rows as $row) {
            $type = $row['type'];
            $id = (int) $row['extension_id'];
            $time = $extensionTimes[$id] ?? 0;
            if ($type === 'file' && $row['element'] === 'joomla') {
                $core = self::update($version, $updates[$id] ?? []);
                $coreTime = $time;
                continue;
            }
            if (!in_array($type, ['component', 'module', 'plugin', 'package', 'template'], true)) {
                continue;
            }
            $manifest = json_decode((string) $row['manifest_cache'], true);
            $installed = plainText($manifest['version'] ?? null);
            [$latest, $available] = self::update($installed, $updates[$id] ?? []);
            $identity = $row['client_id'] . ':' . $row['element'];
            $active = match ($type) {
                'module' => (int) $row['enabled'] === 1 && isset($publishedModules[$identity]),
                'template' => isset($activeTemplates[$identity]),
                'package' => null,
                default => (int) $row['enabled'] === 1,
            };
            if ($type === 'template') {
                $templateTime = max($templateTime, $time);
            } else {
                $extensionTime = max($extensionTime, $time);
            }
            $extensions[] = [
                'id' => hash('sha256', $type . ':' . $row['folder'] . ':' . $identity), 'type' => $type,
                'name' => plainText($manifest['name'] ?? $row['name'], 255) ?? $type,
                'version' => $installed, 'active' => $active, 'latest_version' => $latest, 'update_available' => $available,
            ];
        }
        return [
            'api_version' => '1', 'connector_version' => Settings::VERSION, 'collected_at' => utc($now),
            'cms' => ['type' => 'joomla', 'version' => $version, 'latest_version' => $core[0], 'update_available' => $core[1]],
            'system' => ['php_version' => PHP_VERSION], 'extensions' => $extensions,
            'update_cache' => ['core_checked_at' => utc($coreTime), 'extensions_checked_at' => utc($extensionTime), 'themes_checked_at' => utc($templateTime)],
        ];
    }
}
