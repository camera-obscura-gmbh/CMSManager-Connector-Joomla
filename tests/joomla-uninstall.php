<?php
declare(strict_types=1);

$pdo = new PDO('mysql:host=127.0.0.1;port=' . (int) getenv('CMS_DB_PORT') . ';dbname=cmsmanager;charset=utf8mb4',
    'cmsmanager', getenv('CMS_DB_PASSWORD'));

function expect(bool $result, string $message): void
{
    if (!$result) {
        throw new RuntimeException($message);
    }
}

$extensions = "SELECT extension_id FROM cms_extensions WHERE (type='package' AND element='pkg_cmsmanager')
    OR (type='component' AND element='com_cmsmanager') OR (type='plugin' AND element='cmsmanager' AND folder='webservices')";
if (($argv[1] ?? '') === 'ids') {
    $package = $pdo->query("SELECT e.extension_id, l.update_site_id FROM cms_extensions e
        JOIN cms_update_sites_extensions l ON l.extension_id=e.extension_id
        WHERE e.type='package' AND e.element='pkg_cmsmanager'")->fetch(PDO::FETCH_ASSOC);
    expect(is_array($package) && count($pdo->query($extensions)->fetchAll()) === 3, 'Package fixture is incomplete');
    expect((bool) $pdo->query("SELECT 1 FROM cms_cmsmanager_connector WHERE setting='hash' AND value<>''")->fetchColumn(),
        'Uninstall fixture has no stored token hash');
    echo (int) $package['extension_id'], ' ', (int) $package['update_site_id'], "\n";
    return;
}

$package = (int) $argv[1];
$updateSite = (int) $argv[2];
expect($pdo->query($extensions)->fetchColumn() === false, 'Connector extension entries remain after removal');
expect($pdo->query("SHOW TABLES LIKE 'cms_cmsmanager_connector'")->fetchColumn() === false, 'Connector settings table remains');
expect($pdo->query("SELECT 1 FROM cms_updates WHERE extension_id=$package")->fetchColumn() === false, 'Cached package offer remains');
expect($pdo->query("SELECT 1 FROM cms_update_sites_extensions WHERE extension_id=$package")->fetchColumn() === false,
    'Package update site association remains');
expect($pdo->query("SELECT 1 FROM cms_update_sites WHERE update_site_id=$updateSite")->fetchColumn() === false,
    'Package update site remains');
foreach (['administrator/components/com_cmsmanager', 'plugins/webservices/cmsmanager', 'administrator/manifests/packages/pkg_cmsmanager.xml'] as $path) {
    expect(!file_exists($path), 'Connector files remain: ' . $path);
}
expect((bool) $pdo->query("SELECT 1 FROM cms_users WHERE username='sandbox'")->fetchColumn(), 'Fixture administrator was removed');

echo "Native Joomla uninstall removed the package, settings and update records.\n";
