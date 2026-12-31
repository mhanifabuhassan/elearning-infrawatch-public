<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const PROMPT = 'Password (minimum 14 characters, maximum 72 bytes)';

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database', 'session.connection' => 'sqlite', 'session.table' => 'sessions']);
    }

    public function test_reset_revokes_only_selected_admin_sessions_and_allows_only_new_password(): void
    {
        $old = bin2hex(random_bytes(16));
        $new = ' '.bin2hex(random_bytes(16)).' ';
        $admin = User::factory()->create(['is_admin' => true, 'password' => $old]);
        $other = User::factory()->create(['is_admin' => true])->refresh();
        $this->assertNotEmpty($admin->getRememberToken());
        foreach (['first' => $admin, 'second' => $admin, 'other' => $other] as $key => $owner) {
            DB::table('sessions')->insert(['id' => $key, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        }

        $this->artisan('admin:reset-password')
            ->expectsQuestion('Administrator email', ' '.strtoupper($admin->email).' ')
            ->expectsQuestion(self::PROMPT, $new)
            ->expectsQuestion('Confirm password', $new)
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 2);
        $this->assertTrue($admin->refresh()->remember_token === null);
        $this->assertTrue(Hash::check($new, $admin->password));
        $this->assertTrue($other->fresh()->getAttributes() === $other->getAttributes());
        $this->assertDatabaseMissing('sessions', ['user_id' => $admin->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'other', 'user_id' => $other->id]);
        foreach ([$old, trim($new)] as $wrong) {
            $this->post('/login', ['email' => $admin->email, 'password' => $wrong])->assertSessionHasErrors('email');
            $this->assertGuest();
        }
        $this->post('/login', ['email' => $admin->email, 'password' => $new])->assertRedirect('/');
        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_unknown_and_non_admin_accounts_are_rejected_before_password_prompt(): void
    {
        $user = User::factory()->create()->refresh();
        foreach ([$user->email, 'missing@example.test'] as $email) {
            $this->artisan('admin:reset-password')->expectsQuestion('Administrator email', $email)
                ->expectsOutput('Administrator account not found.')->assertFailed();
        }
        $this->assertTrue($user->fresh()->getAttributes() === $user->getAttributes());
    }

    public function test_invalid_passwords_and_confirmation_leave_account_intact(): void
    {
        $admin = User::factory()->create(['is_admin' => true])->refresh();
        foreach ([bin2hex(random_bytes(6)), bin2hex(random_bytes(37))] as $invalid) {
            $this->artisan('admin:reset-password')->expectsQuestion('Administrator email', $admin->email)
                ->expectsQuestion(self::PROMPT, $invalid)->assertFailed();
        }
        $this->artisan('admin:reset-password')->expectsQuestion('Administrator email', $admin->email)
            ->expectsQuestion(self::PROMPT, bin2hex(random_bytes(16)))
            ->expectsQuestion('Confirm password', bin2hex(random_bytes(16)))->assertFailed();
        $this->assertTrue($admin->fresh()->getAttributes() === $admin->getAttributes());
    }

    public function test_session_failure_rolls_back_password_and_token(): void
    {
        $admin = User::factory()->create(['is_admin' => true])->refresh();
        $new = bin2hex(random_bytes(16));
        config(['session.table' => 'missing_session_table']);
        $this->artisan('admin:reset-password')->expectsQuestion('Administrator email', $admin->email)
            ->expectsQuestion(self::PROMPT, $new)->expectsQuestion('Confirm password', $new)->assertFailed();
        $this->assertTrue($admin->fresh()->getAttributes() === $admin->getAttributes());
    }
}
