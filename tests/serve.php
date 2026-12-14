<?php
declare(strict_types=1);

// The loopback server simulates HTTPS for the Connector API. Joomla admin sessions use HTTP in the fixture.
if (str_starts_with($_SERVER['REQUEST_URI'], '/__cmsmanager/')) {
    if (isset($_SERVER['HTTP_AUTHORIZATION']) || isset($_SERVER['HTTP_COOKIE']) || isset($_SERVER['HTTP_REFERER'])
        || str_contains($_SERVER['HTTP_USER_AGENT'] ?? '', '127.0.0.1')) {
        http_response_code(400);
        return;
    }
    $name = substr($_SERVER['REQUEST_URI'], strlen('/__cmsmanager/'));
    if ($name === 'failed.xml') {
        http_response_code(503);
        return;
    }
    if (in_array($name, ['updates.xml', 'changelog.xml'], true) || preg_match('/^cmsmanager-joomla-[0-9]+\.[0-9]+\.[0-9]+\.zip$/D', $name)) {
        $path = getenv('CMSMANAGER_UPDATE_FIXTURE') . '/' . $name;
        header('Content-Type: ' . (str_ends_with($name, '.xml') ? 'application/xml' : 'application/zip'));
        if (is_file($path)) {
            readfile($path);
            return;
        }
    }
    http_response_code(404);
    return;
}

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/administrator/index.php') {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/administrator/index.php';
    require 'administrator/index.php';
    return;
}

if (($_SERVER['HTTP_X_CMSMANAGER_TEST_TRANSPORT'] ?? '') === 'plain') {
    unset($_SERVER['HTTPS'], $_SERVER['REQUEST_SCHEME']);
} else {
    $_SERVER['HTTPS'] = 'on';
}
if (str_starts_with($_SERVER['REQUEST_URI'], '/api/index.php/')) {
    $_SERVER['SCRIPT_NAME'] = '/api/index.php';
    $_SERVER['PHP_SELF'] = '/api/index.php';
    $_SERVER['PATH_INFO'] = substr($_SERVER['REQUEST_URI'], strlen('/api/index.php'));
    require 'api/index.php';
} else {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['PHP_SELF'] = '/index.php';
    require 'index.php';
}
