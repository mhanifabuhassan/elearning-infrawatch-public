<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubpathTest extends TestCase
{
    use RefreshDatabase;

    public function test_tunnel_authentication_and_api_stay_under_the_mount(): void
    {
        $base = 'https://dashboard.example.test/infrawatch';
        $this->withServerVariables([
            'SCRIPT_FILENAME' => public_path('index.php'),
            'SCRIPT_NAME' => '/infrawatch/index.php',
            'PHP_SELF' => '/infrawatch/index.php',
        ]);
        config(['session.path' => '/infrawatch', 'session.secure' => true]);
        $built = is_file(public_path('build/manifest.json'));
        if (! $built) {
            $this->withoutVite();
        }
        $this->get($base.'/servers')->assertRedirect($base.'/login');
        $this->getJson($base.'/api/status')->assertUnauthorized();
        $login = $this->get($base.'/login')->assertOk()->assertSee('action="'.$base.'/login"', false);
        if ($built) {
            $login->assertSee($base.'/build/assets/', false);
        }
        $this->assertSame('/infrawatch', $login->getCookie(config('session.cookie'))->getPath());
        $password = bin2hex(random_bytes(16));
        $admin = User::factory()->create(['is_admin' => true, 'password' => $password]);
        $this->post($base.'/login', ['email' => $admin->email, 'password' => $password])->assertRedirect($base);
        $this->get($base.'/servers')->assertOk()->assertSee($base.'/servers/create')->assertSee($base.'/logout');
        $this->getJson($base.'/api/status')->assertExactJson(['mode' => 'mock']);
        $this->post($base.'/logout')->assertRedirect($base.'/login');
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->getJson($base.'/api/status')->assertForbidden();
    }
}
