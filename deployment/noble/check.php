<?php

use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;

// Run with the selected release as cwd under example-app. Never display configuration.
require getcwd().'/vendor/autoload.php';

$app = require getcwd().'/bootstrap/app.php';
(new LoadEnvironmentVariables)->bootstrap($app);
(new LoadConfiguration)->bootstrap($app);
$config = $app['config'];
$db = $config->get('database.connections.mariadb');
if (PHP_MAJOR_VERSION !== 8 || PHP_MINOR_VERSION !== 3
    || $config->get('monitoring.mode') !== 'mock'
    || $config->get('cache.default') !== 'database'
    || $config->get('queue.default') !== 'sync'
    || $db['unix_socket'] !== '/run/mysqld/mysqld.sock'
    || $db['database'] !== 'infrawatch' || $db['username'] !== 'example_app'
    || $db['host'] !== '127.0.0.1' || ! empty($db['url'])
    || ! is_writable($config->get('view.compiled'))) {
    exit(1);
}
$url = $config->get('app.url');
$host = parse_url($url, PHP_URL_HOST);
if (! is_string($host) || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
    || ! str_contains($host, '.') || $url !== 'https://'.$host.'/infrawatch'
    || $config->get('session.path') !== '/infrawatch'
    || $config->get('session.cookie') !== 'infrawatch_session'
    || $config->get('session.domain') !== null) {
    exit(1);
}
echo $host;
