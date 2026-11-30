<?php
declare(strict_types=1);

// Joomla derives the base path differently when run under PHP's CLI test server.
$configuration = file_get_contents('configuration.php');
$configuration = preg_replace_callback('/public\s+\$live_site\s*=\s*[^;]*;/', static fn(): string =>
    "public \$live_site = 'https://127.0.0.1:8099';", $configuration, 1, $changed);
if ($changed !== 1 || file_put_contents('configuration.php', $configuration) === false) {
    throw new RuntimeException('Unable to configure the Joomla fixture base URL.');
}

$pdo = new PDO('mysql:host=127.0.0.1;port=' . (int) getenv('CMS_DB_PORT') . ';dbname=cmsmanager;charset=utf8mb4', 'cmsmanager', getenv('CMS_DB_PASSWORD'));
$updated = $pdo->exec("UPDATE cms_extensions SET enabled=1 WHERE type='plugin' AND folder='webservices' AND element='cmsmanager'");
if ($updated !== 1 && !$pdo->query("SELECT 1 FROM cms_extensions WHERE type='plugin' AND folder='webservices' AND element='cmsmanager' AND enabled=1")->fetchColumn()) {
    throw new RuntimeException('CMSManager webservices plugin was not installed.');
}
$pdo->exec("UPDATE cms_cmsmanager_connector SET value='1' WHERE setting='enabled'");
$pdo->prepare("UPDATE cms_cmsmanager_connector SET value=? WHERE setting='hash'")->execute([hash('sha256', $argv[1])]);
