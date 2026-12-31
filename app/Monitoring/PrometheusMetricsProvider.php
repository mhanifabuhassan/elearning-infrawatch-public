<?php

namespace App\Monitoring;

use Illuminate\Support\Carbon;

final class PrometheusMetricsProvider implements MetricsProvider
{
    private const FRESH = 90;

    public function __construct(private PrometheusClient $client) {}

    private function approved(string $target): bool
    {
        return in_array($target, config('monitoring.targets'), true)
            && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $target);
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float) $value) && $value >= 0 ? (float) $value : null;
    }

    // A range vector on /query retains actual sample times, unlike an instant vector.
    private function latest(string $job, string $metrics): array
    {
        $series = $this->client->matrix('{job="'.$job.'",__name__=~"'.$metrics.'"}['.self::FRESH.'s]');
        $allowed = explode('|', $metrics);
        $rows = [];
        $now = now()->timestamp;
        foreach ($series ?? [] as $line) {
            $labels = $line['metric'] ?? null;
            $target = $labels['instance'] ?? null;
            $name = $labels['__name__'] ?? null;
            $values = $line['values'] ?? null;
            if (($labels['job'] ?? null) !== $job || ! is_string($target) || ! in_array($name, $allowed, true)
                || ! is_array($values) || ! array_is_list($values) || ! $values) {
                continue;
            }
            $point = end($values);
            $time = $this->number($point[0] ?? null);
            $value = $this->number($point[1] ?? null);
            if (! is_array($point) || count($point) !== 2 || $time === null || $time < $now - self::FRESH || $time > $now + 1) {
                continue;
            }
            if ($name === 'infrawatch_usage_percent') {
                $resource = $labels['resource'] ?? null;
                if (! in_array($resource, ['cpu', 'ram', 'disk'], true)) {
                    continue;
                }
                $mount = $labels['mountpoint'] ?? null;
                if ($resource === 'disk' && (! is_string($mount) || ! str_starts_with($mount, '/'))) {
                    continue;
                }
                $name = $resource === 'disk' ? 'disk:'.$mount : $resource;
                if ($value > 100) {
                    $value = null;
                }
            }
            // Ambiguous series must not silently overwrite one another.
            $rows[$target][$name] = isset($rows[$target][$name]) ? ['value' => null] : compact('time', 'value');
        }

        return $rows;
    }

    public function readings(iterable $servers): array
    {
        $rows = [];
        $samples = null;
        foreach ($servers as $server) {
            $data = [];
            if ($this->approved($server->target)) {
                $samples ??= $this->latest('node', 'up|node_boot_time_seconds|infrawatch_usage_percent');
                $data = $samples[$server->target] ?? [];
            }
            $up = $data['up']['value'] ?? null;
            $success = $up === 1.0;
            $last = $success ? Carbon::createFromTimestamp($data['up']['time'], config('app.timezone')) : null;
            $scrape = $success ? 'Success' : ($up === 0.0 ? 'Failed' : 'Unknown');
            if (! $success) {
                $data = [];
            }
            $boot = $data['node_boot_time_seconds']['value'] ?? null;
            $uptime = $boot > 0 && $boot <= $last->timestamp ? round(($last->timestamp - $boot) / 86400, 2) : null;
            $cpu = $data['cpu']['value'] ?? null;
            $ram = $data['ram']['value'] ?? null;
            $disk = $data['disk:/']['value'] ?? null;
            $filesystems = ['/' => $disk];
            foreach ($data as $key => $point) {
                if (str_starts_with($key, 'disk:')) {
                    $filesystems[substr($key, 5)] = $point['value'];
                }
            }
            $peak = max($filesystems);
            $status = match (true) {
                in_array(null, [$cpu, $ram, $uptime, ...array_values($filesystems)], true) => 'Unknown',
                max($cpu, $ram) >= 95 || $peak >= 90 => 'Critical',
                max($cpu, $ram) >= 80 || $peak >= 80 => 'Warning',
                default => 'Healthy',
            };
            $rows[$server->id] = compact('cpu', 'ram', 'disk', 'uptime', 'last', 'scrape', 'status', 'filesystems');
        }

        return $rows;
    }

    public function history(string $target, string $range): array
    {
        if (! $this->approved($target) || ! isset(self::RANGES[$range])) {
            return [];
        }
        $step = ['1h' => 60, '24h' => 300, '7d' => 1800][$range];
        $end = intdiv(now()->timestamp, 30) * 30;
        $start = $end - self::RANGES[$range] * 60;
        $selector = '{job="node",instance="'.$target.'"}';
        $usage = 'infrawatch_usage_percent'.$selector;
        $up = 'up'.$selector;
        $fresh = self::FRESH;
        $query = "$usage and (timestamp($usage) >= time() - $fresh) and on(job,instance) (($up == 1) and (timestamp($up) >= time() - $fresh))";
        $series = $this->client->matrix($query, compact('start', 'end', 'step'));
        $points = [];
        $mounts = [];
        foreach ($series ?? [] as $line) {
            $labels = $line['metric'] ?? [];
            $key = $labels['resource'] ?? null;
            if (($labels['instance'] ?? null) !== $target || ($labels['job'] ?? null) !== 'node'
                || ($labels['__name__'] ?? null) !== 'infrawatch_usage_percent'
                || ! in_array($key, ['cpu', 'ram', 'disk'], true) || ! is_array($line['values'] ?? null)) {
                continue;
            }
            if ($key === 'disk') {
                $mount = $labels['mountpoint'] ?? null;
                if (! is_string($mount) || ! str_starts_with($mount, '/')) {
                    continue;
                }
                if ($mount !== '/') {
                    $mounts[$mount] = true;
                    $key = $mount;
                }
            }
            foreach ($line['values'] as $pair) {
                if (! is_array($pair) || count($pair) !== 2 || ! is_int($pair[0] ?? null)) {
                    continue;
                }
                $time = $pair[0];
                $value = $this->number($pair[1] ?? null);
                $points[$time] ??= [];
                $points[$time][$key] = array_key_exists($key, $points[$time]) || $value > 100 ? null : $value;
            }
        }
        $chart = [];
        $hasData = false;
        for ($t = $start; $t <= $end; $t += $step) {
            $chart['labels'][] = date($range === '7d' ? 'D H:i' : 'H:i', $t);
            foreach (['cpu', 'ram', 'disk'] as $key) {
                $value = $points[$t][$key] ?? null;
                $chart[$key][] = $value;
                $hasData = $hasData || $value !== null;
            }
            foreach ($mounts as $mount => $_) {
                $value = $points[$t][$mount] ?? null;
                $chart['mounts'][$mount][] = $value;
                $hasData = $hasData || $value !== null;
            }
        }

        return $hasData ? $chart : [];
    }

    public function websites(): array
    {
        $sites = [];
        $samples = null;
        foreach (config('monitoring.websites') as $host) {
            $samples ??= $this->latest('blackbox', 'up|probe_success|probe_duration_seconds|probe_ssl_earliest_cert_expiry');
            $data = $samples[$host] ?? [];
            if (($data['up']['value'] ?? null) !== 1.0) {
                $data = [];
            }
            $probe = $data['probe_success']['value'] ?? null;
            $duration = $data['probe_duration_seconds']['value'] ?? null;
            $expiry = $data['probe_ssl_earliest_cert_expiry']['value'] ?? null;
            $ms = $duration !== null && $duration <= 120 ? round($duration * 1000, 1) : null;
            $expires = $expiry > 0 && $expiry < 253402300800 ? Carbon::createFromTimestamp($expiry, config('app.timezone')) : null;
            $days = $expires ? (int) floor(($expiry - now()->timestamp) / 86400) : null;
            $status = match (true) {
                $probe === 0.0 => 'Unavailable',
                $probe === 1.0 && $ms !== null && $days !== null => 'Available',
                default => 'Unknown',
            };
            $sites[] = compact('host', 'status', 'ms', 'days', 'expires');
        }

        return $sites;
    }

    public function alerts(iterable $servers): ?array
    {
        $alerts = $this->client->alerts();
        if ($alerts === null) {
            return null;
        }
        $names = [];
        foreach ($servers as $server) {
            if ($this->approved($server->target)) {
                $names['node'][$server->target] = $server->name;
            }
        }
        foreach (config('monitoring.websites') as $site) {
            $names['blackbox'][$site] = $site;
        }
        $rows = [];
        $critical = [];
        foreach ($alerts as $alert) {
            $labels = $alert['labels'] ?? [];
            $job = $labels['job'] ?? null;
            $instance = $labels['instance'] ?? null;
            $state = $alert['state'] ?? null;
            $rule = $labels['alertname'] ?? null;
            if (! is_string($rule) || $rule === '' || ! in_array($state, ['pending', 'firing'], true)) {
                return null;
            }
            if (! is_string($job) || ! is_string($instance)) {
                continue;
            }
            if (! isset($names[$job][$instance])) {
                continue;
            }
            $severity = match ($labels['severity'] ?? null) {
                'critical' => 'Critical','warning' => 'Warning','info' => 'Info',default => 'Unknown',
            };
            $summary = $alert['annotations']['summary'] ?? null;
            unset($labels['severity']);
            ksort($labels);
            $group = hash('sha256', serialize($labels));
            if ($severity === 'Critical' && $state === 'firing') {
                $critical[$group] = true;
            }
            $rows[] = ['group' => $group, 'name' => $names[$job][$instance], 'severity' => $severity,
                'message' => ucfirst($state).' · '.(is_string($summary) && $summary !== '' ? $summary : $rule)];
        }

        return array_values(array_filter($rows, fn ($row) => $row['severity'] !== 'Warning' || ! isset($critical[$row['group']])));
    }
}
