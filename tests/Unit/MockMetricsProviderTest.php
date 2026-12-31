<?php

namespace Tests\Unit;

use App\Monitoring\MockMetricsProvider;
use PHPUnit\Framework\TestCase;

class MockMetricsProviderTest extends TestCase
{
    public function test_missing_telemetry_has_no_fabricated_values(): void
    {
        $provider = new MockMetricsProvider;
        $server = (object) ['id' => 'id', 'target' => 'unmapped'];
        $row = $provider->readings([$server])['id'];
        $this->assertSame('Unknown', $row['status']);
        foreach (['cpu', 'ram', 'disk', 'uptime', 'last'] as $key) {
            $this->assertNull($row[$key]);
        }
        $this->assertSame([], $provider->history('unmapped', '24h'));
    }

    public function test_every_range_ends_at_the_current_sample(): void
    {
        $provider = new MockMetricsProvider;
        foreach (['1h', '24h', '7d'] as $range) {
            $series = $provider->history('demo-web', $range);
            $this->assertCount(61, $series['labels']);
            $this->assertEquals(38, $series['cpu'][60]);
            $this->assertEquals(56.3, $series['ram'][60]);
            $this->assertEquals(42, $series['disk'][60]);
        }
    }
}
