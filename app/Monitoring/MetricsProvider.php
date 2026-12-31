<?php

namespace App\Monitoring;

interface MetricsProvider
{
    public const RANGES = ['1h' => 60, '24h' => 1440, '7d' => 10080];

    /** Keyed by inventory UUID. Null readings indicate unavailable telemetry. */
    public function readings(iterable $servers): array;

    public function history(string $target, string $range): array;

    public function websites(): array;

    /** Null means unavailable, an empty list means no active alerts. */
    public function alerts(iterable $servers): ?array;
}
