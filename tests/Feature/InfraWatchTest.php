<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use Database\Seeders\MockInventorySeeder;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Question\Question;
use Tests\TestCase;

class InfraWatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_administrator_provisioning_login_and_logout(): void
    {
        $email = 'admin@example.test';
        $password = bin2hex(random_bytes(16));
        $this->artisan('admin:create')->expectsQuestion('Administrator email', $email)
            ->expectsQuestion('Password (minimum 14 characters, maximum 72 bytes)', $password)
            ->expectsQuestion('Confirm password', $password)->assertSuccessful();
        $this->assertTrue(Hash::check($password, User::sole()->password));
        $this->get('/login')->assertOk()->assertSee('eLearning InfraWatch')->assertSee('_token');
        $this->post('/login', compact('email', 'password'))->assertRedirect('/');
        $this->assertAuthenticated();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_admin_create_preserves_password_whitespace_for_web_login(): void
    {
        $email = 'operator@example.test';
        $password = ' '.bin2hex(random_bytes(16)).' ';
        // expectsQuestion returns raw answers and skips Symfony's trim and normalizer.
        // Simulate terminal input without invoking Windows hiddeninput.exe in CI.
        $output = new class(new ArrayInput([]), new BufferedOutput) extends OutputStyle
        {
            public array $answers;

            public function askQuestion(Question $question): mixed
            {
                $answer = array_shift($this->answers);
                if ($question->isTrimmable()) {
                    $answer = trim($answer);
                }

                return $question->getNormalizer() ? ($question->getNormalizer())($answer) : $answer;
            }
        };
        $output->answers = [strtoupper($email), $password."\r\n", $password."\r\n"];
        $this->app->bind(OutputStyle::class, fn () => $output);
        $this->assertSame(0, Artisan::call('admin:create'));
        $admin = User::sole();
        $this->assertTrue(Hash::check($password, $admin->password));
        $this->post('/login', ['email' => $email, 'password' => trim($password)])->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->post('/login', compact('email', 'password'))->assertRedirect('/');
        $this->assertAuthenticatedAs($admin, 'web');
        $this->get('/')->assertOk();
    }

    public function test_non_admin_cannot_login_and_attempts_are_limited(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
            $this->assertGuest();
        }
        $this->post('/login')->assertStatus(429);
    }

    public function test_access_controls(): void
    {
        $this->seed(MockInventorySeeder::class);
        $path = '/servers/'.Server::first()->id;
        $paths = ['/', '/alerts', '/websites', '/servers', '/servers/create', $path, $path.'/edit'];
        foreach ($paths as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }
        $this->post('/servers')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        foreach ($paths as $uri) {
            $this->get($uri)->assertForbidden();
        }
        $this->post('/servers')->assertForbidden();
        $this->put($path)->assertForbidden();
        $this->delete($path)->assertForbidden();
    }

    public function test_inventory_validation_and_lifecycle(): void
    {
        $this->actingAs($this->admin());
        $this->get('/servers/create')->assertOk();
        $data = ['target' => 'demo-api', 'environment' => 'Development', 'name' => '<script>test</script>', 'enabled' => 1];
        $this->post('/servers', ['target' => 'https://example.test'] + $data)->assertSessionHasErrors('target');
        $this->post('/servers', $data)->assertRedirect('/servers');
        $this->post('/servers', $data)->assertSessionHasErrors('target');
        $server = Server::sole();
        $path = '/servers/'.$server->id;
        $this->get('/servers')->assertSee($data['name']);
        $this->get($path.'/edit')->assertOk();
        $this->put($path, ['enabled' => 0, 'name' => 'Edited'] + $data)->assertRedirect('/servers');
        $this->assertSame('Edited', $server->refresh()->name);
        $this->get('/')->assertDontSee('Edited');
        $this->get($path)->assertNotFound();
        $this->delete($path)->assertRedirect('/servers');
        $this->assertDatabaseCount('servers', 0);
    }

    public function test_mock_monitoring_and_history(): void
    {
        $this->actingAs($this->admin());
        $this->seed(MockInventorySeeder::class);
        $this->get('/')->assertOk()->assertSee('Mock data')->assertSee('Asia/Kuala_Lumpur')
            ->assertViewHas('counts', fn ($c) => $c['Healthy'] === 2 && $c['Warning'] === 1 && $c['Critical'] === 1 && $c['Unknown'] === 1)
            ->assertSee('84.4%')->assertSee('Availability · Unknown');
        $this->get('/websites')->assertOk()->assertSee('18 days')->assertSee('Unknown')->assertSee('184 ms');
        $this->get('/alerts')->assertOk()->assertSee('Root disk')->assertSee('Telemetry unavailable');
        $path = '/servers/'.Server::whereTarget('demo-web')->first()->id;
        foreach (['1h', '24h', '7d'] as $range) {
            $this->get($path.'?range='.$range)->assertOk()->assertSee('data-chart')->assertViewHas('range', $range);
        }
        $this->get($path.'?range=8d')->assertSessionHasErrors('range');
        $this->get('/servers/'.Server::whereTarget('demo-cache')->first()->id)
            ->assertSee('Scrape · Failed')->assertDontSee('data-chart');
        Http::assertNothingSent();
    }

    public function test_live_mode_never_substitutes_fixtures(): void
    {
        config(['monitoring.mode' => 'prometheus', 'monitoring.endpoint' => '']);
        $this->actingAs($this->admin())->get('/')->assertStatus(503)->assertDontSee('Mock data');
        Http::assertNothingSent();
    }
}
