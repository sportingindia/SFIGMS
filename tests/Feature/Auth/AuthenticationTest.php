<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_login_rejects_empty_payload_with_required_messages(): void
    {
        $response = $this->post('/login', []);

        $response->assertInvalid([
            'email' => 'The email field is required.',
            'password' => 'The password field is required.',
        ]);
        $this->assertGuest();
    }

    public function test_login_rejects_malformed_email_address(): void
    {
        $response = $this->post('/login', [
            'email' => 'not-an-email',
            'password' => 'password',
        ]);

        $response->assertInvalid(['email' => 'The email field must be a valid email address.']);
        $this->assertGuest();
    }

    public function test_login_rejects_non_string_credentials(): void
    {
        $response = $this->post('/login', [
            'email' => ['user@example.com'],
            'password' => ['password'],
        ]);

        $response->assertInvalid([
            'email' => 'The email field must be a string.',
            'password' => 'The password field must be a string.',
        ]);
        $this->assertGuest();
    }

    public function test_invalid_password_returns_generic_failure_message(): void
    {
        $user = User::factory()->create();

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertInvalid(['email' => 'These credentials do not match our records.']);
        $response->assertSessionHasInput('email', $user->email);
        $response->assertSessionMissing('_old_input.password');
    }

    public function test_unknown_email_returns_the_same_message_as_a_wrong_password(): void
    {
        $response = $this->post('/login', [
            'email' => 'nobody@example.com',
            'password' => 'password',
        ]);

        $response->assertInvalid(['email' => 'These credentials do not match our records.']);
        $this->assertGuest();
    }

    public function test_login_redirects_to_the_intended_url(): void
    {
        $user = User::factory()->create();
        $this->get('/profile')->assertRedirect(route('login'));

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('profile.edit'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_remember_me_sets_the_recaller_cookie_and_stores_a_remember_token(): void
    {
        $user = User::factory()->create(['remember_token' => null]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'remember' => 'on',
        ]);

        $response->assertCookie(Auth::guard('web')->getRecallerName());
        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_login_without_remember_me_does_not_set_the_recaller_cookie(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
    }

    public function test_login_email_is_matched_case_insensitively(): void
    {
        $user = User::factory()->create(['email' => 'mixed.case@example.com']);

        $this->post('/login', [
            'email' => 'Mixed.Case@Example.COM',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_sixth_login_attempt_is_locked_out_after_five_failures(): void
    {
        Event::fake([Lockout::class]);
        $this->freezeTime();
        $user = User::factory()->create();
        $this->failLoginAttempts($user->email, 5);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertInvalid(['email' => 'Too many login attempts. Please try again in 60 seconds.']);
        $this->assertGuest();
        Event::assertDispatched(Lockout::class);
    }

    public function test_fifth_failed_attempt_is_not_yet_locked_out(): void
    {
        $user = User::factory()->create();
        $this->failLoginAttempts($user->email, 4);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_lockout_expires_after_sixty_seconds(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $this->failLoginAttempts($user->email, 5);
        $this->travel(61)->seconds();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_successful_login_resets_the_failed_attempt_counter(): void
    {
        $user = User::factory()->create();
        $this->failLoginAttempts($user->email, 4);
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/logout');
        $this->failLoginAttempts($user->email, 4);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_lockout_counts_attempts_regardless_of_email_letter_case(): void
    {
        $user = User::factory()->create(['email' => 'victim@example.com']);
        $this->failLoginAttempts('VICTIM@example.com', 5);

        $response = $this->post('/login', [
            'email' => 'victim@example.com',
            'password' => 'password',
        ]);

        $response->assertInvalid(['email' => 'Too many login attempts.']);
        $this->assertGuest();
    }

    public function test_lockout_of_one_email_does_not_block_another_email_from_the_same_ip(): void
    {
        $lockedOut = User::factory()->create();
        $other = User::factory()->create();
        $this->failLoginAttempts($lockedOut->email, 5);

        $this->post('/login', [
            'email' => $other->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($other);
    }

    public function test_lockout_of_one_ip_does_not_block_the_same_email_from_another_ip(): void
    {
        $user = User::factory()->create();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1']);
        $this->failLoginAttempts($user->email, 5);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_invalidates_the_session_and_regenerates_the_csrf_token(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['secret' => 'value']);
        $tokenBefore = session()->token();

        $response = $this->post('/logout');

        $response->assertSessionMissing('secret');
        $this->assertNotSame($tokenBefore, session()->token());
        $this->assertGuest();
    }

    public function test_logged_out_user_can_no_longer_reach_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/logout');

        $response = $this->get('/dashboard');

        $response->assertRedirect(route('login'));
    }

    private function failLoginAttempts(string $email, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->post('/login', ['email' => $email, 'password' => 'wrong-password']);
        }
    }
}
