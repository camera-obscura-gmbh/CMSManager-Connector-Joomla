<?php
declare(strict_types=1);

use Joomla\CMS\Changelog\Changelog;
use Joomla\CMS\Factory;
use Joomla\CMS\Updater\Updater;
use Joomla\Console\Application;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());
$_SERVER['HTTP_HOST'] = '127.0.0.1:8099';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

function check(bool $result, string $message): void
{
    if (!$result) {
        throw new RuntimeException($message);
    }
}

$container = Factory::getContainer();
foreach (['session', 'JSession', \Joomla\CMS\Session\Session::class, \Joomla\Session\Session::class, \Joomla\Session\SessionInterface::class] as $alias) {
    $container->alias($alias, 'session.cli');
}
$app = $container->get(Application::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();
$pdo = new PDO('mysql:host=127.0.0.1;port=' . getenv('CMS_DB_PORT') . ';dbname=cmsmanager;charset=utf8mb4', 'cmsmanager', getenv('CMS_DB_PASSWORD'));
$expected = 'https://github.com/camera-obscura-gmbh/CMSManager-Connector-Joomla/releases/latest/download/updates.xml';
$site = $pdo->query("SELECT e.extension_id, s.update_site_id, s.location
    FROM cms_extensions e JOIN cms_update_sites_extensions l ON e.extension_id=l.extension_id
    JOIN cms_update_sites s ON l.update_site_id=s.update_site_id
    WHERE e.type='package' AND e.element='pkg_cmsmanager'")->fetch(PDO::FETCH_ASSOC);
check(is_array($site) && $site['location'] === $expected, 'The native package update site was not registered');
$extension = (int) $site['extension_id'];
$siteId = (int) $site['update_site_id'];
$version = $argv[1];
$pdo->exec("UPDATE cms_extensions SET manifest_cache=JSON_SET(manifest_cache, '$.version', '0.0.1') WHERE extension_id=$extension");
$settings = $pdo->query("SELECT setting,value FROM cms_cmsmanager_connector WHERE setting IN ('hash','enabled') ORDER BY setting")->fetchAll(PDO::FETCH_KEY_PAIR);
$pdo->exec("UPDATE cms_update_sites SET location='http://127.0.0.1:8099/__cmsmanager/failed.xml' WHERE update_site_id=$siteId");
check(!Updater::getInstance()->findUpdates($extension), 'The unavailable source produced a false update');
$pdo->exec("UPDATE cms_update_sites SET location='http://127.0.0.1:8099/__cmsmanager/updates.xml',enabled=1 WHERE update_site_id=$siteId");
check(Updater::getInstance()->findUpdates($extension), 'Joomla did not discover the package update');
$update = $pdo->query("SELECT update_id,version,changelogurl FROM cms_updates WHERE extension_id=$extension")->fetch(PDO::FETCH_ASSOC);
check(is_array($update) && $update['version'] === $version, 'Incorrect Joomla update candidate');
check($update['changelogurl'] === 'http://127.0.0.1:8099/__cmsmanager/changelog.xml', 'Missing update changelog URL');
$history = new Changelog();
$history->setVersion($version);
check($history->loadFromXml($update['changelogurl']) && !empty($history->get('change')->data),
    'Joomla could not read the changes for the offered package');
$model = $app->bootComponent('com_installer')->getMVCFactory()->createModel('Update', 'Administrator', ['ignore_request' => true]);
$model->update([(int) $update['update_id']], Updater::STABILITY_STABLE);
check((bool) $model->getState('result'), 'The native Joomla update failed');
$installed = $pdo->query("SELECT manifest_cache FROM cms_extensions WHERE extension_id=$extension")->fetchColumn();
check(json_decode($installed, true)['version'] === $version, 'Incorrect installed Joomla package version');
$updated = $pdo->query("SELECT setting,value FROM cms_cmsmanager_connector WHERE setting IN ('hash','enabled') ORDER BY setting")->fetchAll(PDO::FETCH_KEY_PAIR);
check($updated === $settings, 'The settings or token were lost');
echo "Native Joomla discovery, unavailable source handling and upgrade passed.\n";
