<?php
declare(strict_types=1);

$pdo = new PDO('mysql:host=127.0.0.1;port=' . (int) getenv('CMS_DB_PORT') . ';dbname=cmsmanager;charset=utf8mb4', 'cmsmanager', getenv('CMS_DB_PASSWORD'));
$updated = $pdo->exec("UPDATE cms_extensions SET enabled=1 WHERE type='plugin' AND folder='webservices' AND element='cmsmanager'");
if ($updated !== 1 && !$pdo->query("SELECT 1 FROM cms_extensions WHERE type='plugin' AND folder='webservices' AND element='cmsmanager' AND enabled=1")->fetchColumn()) {
    throw new RuntimeException('CMSManager webservices plugin was not installed.');
}
$pdo->exec("UPDATE cms_cmsmanager_connector SET value='1' WHERE setting='enabled'");
$pdo->prepare("UPDATE cms_cmsmanager_connector SET value=? WHERE setting='hash'")->execute([hash('sha256', $argv[1])]);
