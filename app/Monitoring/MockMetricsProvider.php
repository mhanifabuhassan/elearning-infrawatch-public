<?php

namespace App\Monitoring;

class MockMetricsProvider implements MetricsProvider
{
    // CPU %, total and available GiB, root disk %, uptime in days.
    private const SAMPLES = [
        'demo-web' => [38, 16, 7, 42, 46],
        'demo-db' => [65, 32, 5, 72, 19],
        'demo-worker' => [52, 8, 4, 93, 12],
        'demo-media' => [24, 16, 10, 61, 88],
        'demo-api' => [29, 8, 5, 32, 23],
    ];

    private function sample(string $target): array
    {
        if (! isset(self::SAMPLES[$target])) {
            return ['cpu' => null, 'ram' => null, 'disk' => null, 'uptime' => null, 'status' => 'Unknown',
                'scrape' => $target === 'demo-cache' ? 'Failed' : 'Unavailable',
                'last' => $target === 'demo-cache' ? now()->subMinutes(14) : null];
        }
        [$cpu,$total,$available,$disk,$uptime] = self::SAMPLES[$target];
        $ram = round(100 * (1 - $available / $total), 1);
        // Fixtures represent sustained values, not a live rule evaluator.
        $status = match (true) {
            max($cpu, $ram) >= 95 || $disk >= 90 => 'Critical',
            max($cpu, $ram, $disk) >= 80 => 'Warning',
            default => 'Healthy',
        };

        return compact('cpu', 'ram', 'disk', 'uptime', 'status') + ['scrape' => 'Success', 'last' => now()->subSeconds(18)];
    }

    public function readings(iterable $servers): array
    {
        $rows = [];
        foreach ($servers as $server) {
            $rows[$server->id] = $this->sample($server->target);
        }

        return $rows;
    }

    public function history(string $target, string $range): array
    {
        $minutes = self::RANGES[$range];
        $sample = $this->sample($target);
        if ($sample['status'] === 'Unknown') {
            return [];
        }
        $chart = [];
        for ($i = 60; $i >= 0; $i--) {
            $chart['labels'][] = $sample['last']->copy()->subMinutes($minutes * $i / 60)->format($range === '7d' ? 'D H:i' : 'H:i');
            foreach (['cpu' => 12, 'ram' => 4, 'disk' => 1] as $key => $scale) {
                $chart[$key][] = round($sample[$key] + $scale * sin($i / $scale + $i / 3) * cos($i / 7), 1);
            }
        }

        return $chart;
    }

    public function websites(): array
    {
        return [
            ['host' => 'learn.example.test', 'status' => 'Available', 'ms' => 184, 'days' => 82],
            ['host' => 'courses.example.test', 'status' => 'Available', 'ms' => 312, 'days' => 18],
            ['host' => 'archive.example.test', 'status' => 'Unknown', 'ms' => null, 'days' => null],
        ];
    }

    public function alerts(iterable $servers): array
    {
        $alerts = [];
        foreach ($servers as $server) {
            $row = $this->sample($server->target);
            if ($row['status'] !== 'Healthy') {
                $alerts[] = [
                    'name' => $server->name,
                    'severity' => $row['status'] === 'Unknown' ? 'Warning' : $row['status'],
                    'message' => match ($server->target) {
                        'demo-db' => 'RAM usage above 80% for 5 minutes',
                        'demo-worker' => 'Root disk usage above 90% for 5 minutes',
                        default => 'Telemetry unavailable · host status unknown',
                    },
                ];
            }
        }
        foreach ($this->websites() as $site) {
            if ($site['days'] === null || $site['days'] <= 30) {
                $alerts[] = ['name' => $site['host'], 'severity' => $site['days'] !== null && $site['days'] <= 7 ? 'Critical' : 'Warning',
                    'message' => $site['days'] === null ? 'Probe data unavailable' : 'TLS certificate expires within 30 days'];
            }
        }

        return $alerts;
    }
}
