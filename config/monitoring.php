<?php

$mode = env('METRICS_MODE', 'mock');
$aliases = static fn (string $key) => array_values(array_unique(array_filter(
    array_map('trim', explode(',', (string) env($key, ''))),
    static fn ($alias) => preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $alias)
)));

return [
    'mode' => $mode,
    'targets' => $mode === 'mock'
        ? ['demo-web', 'demo-db', 'demo-worker', 'demo-cache', 'demo-media', 'demo-api']
        : $aliases('PROMETHEUS_NODES'),
    'websites' => $aliases('PROMETHEUS_WEBSITES'),
    'endpoint' => env('PROMETHEUS_URL', ''),
    // Separate reviewed policy from the runtime selection.
    'approved_endpoints' => ['http://127.0.0.1:9090'],
    'connect_timeout' => (int) env('PROMETHEUS_CONNECT_TIMEOUT', 2),
    'timeout' => (int) env('PROMETHEUS_TIMEOUT', 5),
];
