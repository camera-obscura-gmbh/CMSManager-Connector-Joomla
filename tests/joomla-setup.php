<?php
declare(strict_types=1);

// Joomla derives the base path differently when run under PHP's CLI test server.
$configuration = file_get_contents('configuration.php');
$configuration = preg_replace_callback('/public\s+\$live_site\s*=\s*[^;]*;/', static fn(): string =>
    "public \$live_site = 'http://127.0.0.1:8099';", $configuration, 1, $changed);
if ($changed !== 1 || file_put_contents('configuration.php', $configuration) === false) {
    throw new RuntimeException('Unable to configure the Joomla fixture base URL.');
}

$pdo = new PDO('mysql:host=127.0.0.1;port=' . (int) getenv('CMS_DB_PORT') . ';dbname=cmsmanager;charset=utf8mb4', 'cmsmanager', getenv('CMS_DB_PASSWORD'));
$updated = $pdo->exec("UPDATE cms_extensions SET enabled=1 WHERE type='plugin' AND folder='webservices' AND element='cmsmanager'");
if ($updated !== 1 && !$pdo->query("SELECT 1 FROM cms_extensions WHERE type='plugin' AND folder='webservices' AND element='cmsmanager' AND enabled=1")->fetchColumn()) {
    throw new RuntimeException('CMSManager webservices plugin was not installed.');
}
$manager = $pdo->query("SELECT id FROM cms_usergroups WHERE title='Manager'")->fetchColumn();
$asset = $pdo->query("SELECT id, rules FROM cms_assets WHERE name='com_cmsmanager'")->fetch(PDO::FETCH_ASSOC);
if ($manager === false || $asset === false) {
    throw new RuntimeException('Unable to set up the delegated Joomla administrator.');
}
$rules = json_decode($asset['rules'], true, flags: JSON_THROW_ON_ERROR);
$rules['core.manage'][(int) $manager] = 0;
$pdo->prepare('UPDATE cms_assets SET rules=? WHERE id=?')->execute([json_encode($rules, JSON_THROW_ON_ERROR), $asset['id']]);
