<?php

// Run from the staged release as example-app, never as root. No DB queries or migrations.
require getcwd().'/vendor/autoload.php';

use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;

foreach (['curl', 'fileinfo', 'mbstring', 'openssl', 'pdo_mysql', 'xml'] as $extension) {
    if (! extension_loaded($extension)) {
        exit(1);
    }
}

$app = require getcwd().'/bootstrap/app.php';
(new LoadEnvironmentVariables)->bootstrap($app);
(new LoadConfiguration)->bootstrap($app);
$config = $app['config'];
$db = $config->get('database.connections.mariadb');
$key = $config->get('app.key');
$host = parse_url((string) $config->get('app.url'), PHP_URL_HOST);

if ($config->get('app.env') !== 'production'
    || $config->get('app.debug') !== false
    || ! is_string($host) || $host === '' || str_ends_with($host, '.invalid')
    || parse_url($config->get('app.url'), PHP_URL_SCHEME) !== 'https'
    || ! is_string($key) || ! str_starts_with($key, 'base64:')
    || strlen((string) base64_decode(substr($key, 7), true)) !== 32
    || $config->get('database.default') !== 'mariadb'
    || ! empty($db['url']) || empty($db['database']) || empty($db['password'])
    || empty($db['username']) || strtolower(trim($db['username'])) === 'root'
    || $config->get('session.driver') !== 'database'
    || $config->get('session.connection') !== null
    || $config->get('session.secure') !== true || $config->get('session.http_only') !== true
    || ! in_array($config->get('session.same_site'), ['lax', 'strict'], true)
    || ! in_array($config->get('monitoring.mode'), ['mock', 'prometheus'], true)) {
    exit(1);
}

if ($config->get('monitoring.mode') === 'prometheus'
    && ($config->get('monitoring.endpoint') !== 'http://127.0.0.1:9090'
        || empty($config->get('monitoring.targets')))) {
    exit(1);
}

$manifest = json_decode(file_get_contents('public/build/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
foreach (['resources/css/app.css', 'resources/js/app.js'] as $entry) {
    if (! isset($manifest[$entry]['file']) || ! is_file('public/build/'.$manifest[$entry]['file'])) {
        exit(1);
    }
}
