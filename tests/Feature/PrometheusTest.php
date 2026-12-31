<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Monitoring\MetricsProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PrometheusTest extends TestCase
{
    use RefreshDatabase;

    private Server $server;

    private const URL = 'http://127.0.0.1:9090';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite();
        $this->freezeSecond();
        config(['monitoring.mode' => 'prometheus', 'monitoring.endpoint' => self::URL,
            'monitoring.targets' => ['alpha'], 'monitoring.websites' => ['portal']]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->server = Server::create(['target' => 'alpha', 'name' => 'Alpha', 'enabled' => true, 'environment' => 'Staging']);
    }

    private function line(string $metric, mixed $value, array $extra = [], int $age = 10): array
    {
        return ['metric' => $extra + ['job' => 'node', 'instance' => 'alpha', '__name__' => $metric],
            'values' => [[now()->timestamp - $age, (string) $value]]];
    }

    private function matrix(array $lines): array
    {
        return ['status' => 'success', 'data' => ['resultType' => 'matrix', 'result' => $lines]];
    }

    private function node(): array
    {
        return [
            $this->line('up', 1),
            $this->line('node_boot_time_seconds', now()->timestamp - 86410),
            $this->line('infrawatch_usage_percent', 30, ['resource' => 'cpu']),
            $this->line('infrawatch_usage_percent', 60, ['resource' => 'ram']),
            $this->line('infrawatch_usage_percent', 40, ['resource' => 'disk', 'mountpoint' => '/']),
        ];
    }

    public function test_live_overview_and_cache(): void
    {
        Http::fake(['*' => Http::response($this->matrix($this->node()))]);
        $this->get('/')->assertOk()->assertSee('Prometheus')->assertDontSee('Mock data')
            ->assertSee('30%')->assertSee('60%')->assertSee('40%')->assertSee('1 day')
            ->assertViewHas('counts', ['Healthy' => 1]);
        $this->get('/')->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), self::URL.'/api/v1/query?') && str_contains($r['query'], 'node_boot_time_seconds'));
    }

    public function test_cached_samples_age_out_before_the_response_cache_expires(): void
    {
        $node = $this->node();
        $node[0] = $this->line('up', 1, [], 88);
        Http::fake(['*' => Http::response($this->matrix($node))]);
        $this->get('/')->assertViewHas('counts', ['Healthy' => 1]);
        $this->travel(4)->seconds();
        $this->get('/')->assertViewHas('counts', ['Unknown' => 1])->assertDontSee('30%');
        Http::assertSentCount(1);
    }

    public function test_unauthorized_visitors_cannot_trigger_live_queries(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create());
        $this->get('/')->assertForbidden();
        $this->get('/alerts')->assertForbidden();
        $this->get('/websites')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_missing_stale_nonfinite_and_failed_data_are_unknown(): void
    {
        $node = $this->node();
        $stale = $node;
        $stale[2]['values'][0][0] -= 100;
        $invalid = $node;
        $invalid[3]['values'][0][1] = 'NaN';
        $failed = $node;
        $failed[0] = $this->line('up', 0);
        $sequence = Http::fakeSequence();
        foreach ([array_slice($node, 0, 4), $stale, $invalid, $failed, [], [['metric' => false, 'values' => 'bad']]] as $input) {
            $sequence->push($this->matrix($input));
        }
        $sequence->push('broken JSON')->push(['status' => 'error', 'error' => 'private details'])->push('unavailable', 503);
        for ($i = 0; $i < 9; $i++) {
            $this->travel(11)->seconds();
            $response = $this->get('/')->assertOk()->assertViewHas('counts', ['Unknown' => 1])->assertDontSee('private details');
            if ($i === 3) {
                $response->assertSee('Scrape · Failed')->assertSee('Availability · Unknown');
            }
        }
        Http::assertSentCount(9);
    }

    public function test_connection_failure_is_not_an_empty_alert_list_or_healthy_site(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $this->get('/')->assertOk()->assertViewHas('counts', ['Unknown' => 1]);
        $this->get('/alerts')->assertOk()->assertSee('Alert information unavailable')->assertDontSee('No active');
        $this->get('/websites')->assertOk()->assertSee('portal')->assertSee('Unknown')->assertDontSee('Available');
    }

    public function test_redirect_is_not_followed(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://unapproved.invalid'])]);
        $this->get('/')->assertViewHas('counts', ['Unknown' => 1]);
        Http::assertSentCount(1);
    }

    public function test_unapproved_endpoints_and_inventory_input_never_send_requests(): void
    {
        Http::fake();
        $this->server->update(['target' => 'unapproved']);
        $this->get('/')->assertViewHas('counts', ['Unknown' => 1]);
        $provider = app(MetricsProvider::class);
        $this->assertSame([], $provider->history('alpha', '8y'));
        $this->assertSame([], $provider->history('alpha"} or up', '1h'));
        foreach (['http://localhost:9090', self::URL.'@example.test', self::URL.'/other', 'http://169.254.169.254', 'file:///tmp/example'] as $url) {
            config(['monitoring.endpoint' => $url]);
            $this->get('/')->assertStatus(503);
        }
        Http::assertNothingSent();
    }

    public function test_history_is_aligned_with_gaps_and_disk_peak_is_visible(): void
    {
        $node = $this->node();
        $node[] = $this->line('infrawatch_usage_percent', 93, ['resource' => 'disk', 'mountpoint' => '/data']);
        $line = $node[2];
        $end = intdiv(now()->timestamp, 30) * 30;
        $line['values'] = [[$end - 120, '0'], [$end, '35']];
        $disk = $node[5];
        $disk['values'] = [[$end, '93']];
        Http::fake([self::URL.'/api/v1/query_range*' => Http::response($this->matrix([$line, $disk])),
            self::URL.'/api/v1/query*' => Http::response($this->matrix($node))]);
        $this->get('/servers/'.$this->server->id.'?range=1h')->assertOk()->assertSee('Critical')->assertSee('/data')->assertSee('93%')
            ->assertViewHas('chart', fn ($c) => array_slice($c['cpu'], -3) === [0.0, null, 35.0] && $c['ram'][60] === null && $c['mounts']['/data'][60] === 93.0);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'query_range') && $r['end'] - $r['start'] === 3600 && $r['step'] == 60);
    }

    public function test_blackbox_checks_and_expiry(): void
    {
        $lines = [];
        config(['monitoring.websites' => ['portal', 'down', 'missing']]);
        foreach (['portal' => 1, 'down' => 0, 'missing' => 1] as $host => $probe) {
            $metrics = ['up' => 1, 'probe_success' => $probe, 'probe_duration_seconds' => 0.124];
            if ($host === 'portal') {
                $metrics['probe_ssl_earliest_cert_expiry'] = now()->addDays(6)->timestamp;
            }
            foreach ($metrics as $key => $value) {
                $lines[] = $this->line($key, $value, ['job' => 'blackbox', 'instance' => $host]);
            }
        }
        Http::fake(['*' => Http::response($this->matrix($lines))]);
        $this->get('/websites')->assertOk()->assertSee('124 ms')->assertSee('6 days')->assertSee('Critical')
            ->assertViewHas('sites', fn ($s) => array_column($s, 'status') === ['Available', 'Unavailable', 'Unknown']);
    }

    public function test_alerts_are_scoped_and_recover_after_cache_expiry(): void
    {
        $alert = ['labels' => ['instance' => 'alpha', 'job' => 'node', 'alertname' => 'DiskFull', 'severity' => 'critical'], 'state' => 'firing'];
        $other = $alert;
        $other['labels']['instance'] = 'other';
        $other['labels']['alertname'] = 'Unrelated';
        $warning = $alert;
        $warning['labels']['severity'] = 'warning';
        Http::fakeSequence()->push(['status' => 'success', 'data' => ['alerts' => [$warning, $alert, $other]]])
            ->push(['status' => 'success', 'data' => ['alerts' => []]])->push(['status' => 'success', 'data' => ['alerts' => [[]]]]);
        $this->get('/alerts')->assertOk()->assertSee('Firing')->assertSee('DiskFull')->assertSee('Critical')->assertDontSee('Unrelated')->assertDontSee('Warning');
        $this->travel(11)->seconds();
        $this->get('/alerts')->assertSee('No active alerts');
        $this->travel(11)->seconds();
        $this->get('/alerts')->assertSee('Alert information unavailable');
    }
}
