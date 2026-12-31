<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// The protected input is redirected by the operator. No secret in argv or application files.
$password = rtrim(stream_get_contents(STDIN), "\r\n");
if ($password === '' || strpbrk($password, "\r\n\0") !== false) {
    exit(1);
}
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (config('monitoring.mode') !== 'mock' || config('database.default') !== 'mariadb') {
    exit(1);
}
config(['database.connections.mariadb.username' => 'example_migrate',
    'database.connections.mariadb.password' => $password]);
DB::purge('mariadb');
exit($kernel->call('migrate', ['--force' => true]));
