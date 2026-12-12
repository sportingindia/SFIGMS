<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_reset_link_request_shows_confirmation_status(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);

        $response->assertRedirect('/forgot-password');
        $response->assertSessionHas('status', 'We have emailed your password reset link.');
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_reset_link_request_rejects_missing_email(): void
    {
        Notification::fake();

        $response = $this->post('/forgot-password', []);

        $response->assertInvalid(['email' => 'The email field is required.']);
        Notification::assertNothingSent();
    }

    public function test_reset_link_request_rejects_malformed_email(): void
    {
        Notification::fake();

        $response = $this->post('/forgot-password', ['email' => 'not-an-email']);

        $response->assertInvalid(['email' => 'The email field must be a valid email address.']);
        Notification::assertNothingSent();
    }

    public function test_reset_link_request_for_unknown_email_reports_that_no_user_exists(): void
    {
        Notification::fake();

        $response = $this->post('/forgot-password', ['email' => 'nobody@example.com']);

        $response->assertInvalid(['email' => "We can't find a user with that email address."]);
        $response->assertSessionHasInput('email', 'nobody@example.com');
        Notification::assertNothingSent();
    }

    public function test_reset_link_request_matches_email_case_insensitively(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'mixed.case@example.com']);

        $this->post('/forgot-password', ['email' => 'Mixed.Case@Example.COM']);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_second_reset_link_request_within_sixty_seconds_is_throttled(): void
    {
        Notification::fake();
        $this->freezeTime();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);
        $this->travel(59)->seconds();

        $response = $this->post('/forgot-password', ['email' => $user->email]);

        $response->assertInvalid(['email' => 'Please wait before retrying.']);
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_reset_link_can_be_requested_again_after_sixty_seconds(): void
    {
        Notification::fake();
        $this->freezeTime();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);
        $this->travel(61)->seconds();

        $response = $this->post('/forgot-password', ['email' => $user->email]);

        $response->assertSessionHasNoErrors();
        Notification::assertSentToTimes($user, ResetPassword::class, 2);
    }

    public function test_reset_password_screen_prefills_the_email_from_the_query_string(): void
    {
        $response = $this->get('/reset-password/some-token?email=prefill@example.com');

        $response->assertOk();
        $response->assertSee('value="prefill@example.com"', false);
        $response->assertSee('value="some-token"', false);
    }

    public function test_reset_password_screen_escapes_the_email_query_parameter(): void
    {
        $response = $this->get('/reset-password/some-token?email='.urlencode('"><script>alert(1)</script>'));

        $response->assertOk();
        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertSee('&lt;script&gt;', false);
    }

    public function test_successful_reset_updates_password_rotates_remember_token_and_dispatches_event(): void
    {
        Event::fake([PasswordReset::class]);
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $token = Password::createToken($user);

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', 'Your password has been reset.');
        $user->refresh();
        $this->assertTrue(Hash::check('brand-new-pass', $user->password));
        $this->assertNotSame('old-remember-token', $user->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertGuest();
        Event::assertDispatched(PasswordReset::class, fn (PasswordReset $event): bool => $event->user->is($user));
    }

    public function test_user_can_log_in_with_the_new_password_after_reset(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'brand-new-pass']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_reset_with_invalid_token_is_rejected_and_password_is_unchanged(): void
    {
        $user = User::factory()->create();
        $originalHash = $user->password;

        $response = $this->post('/reset-password', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertInvalid(['email' => 'This password reset token is invalid.']);
        $response->assertSessionHasInput('email', $user->email);
        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_reset_token_of_one_user_cannot_reset_another_users_password(): void
    {
        $owner = User::factory()->create();
        $victim = User::factory()->create();
        $originalHash = $victim->password;
        $token = Password::createToken($owner);

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $victim->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertInvalid(['email' => 'This password reset token is invalid.']);
        $this->assertSame($originalHash, $victim->fresh()->password);
    }

    public function test_reset_token_expires_after_sixty_minutes(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $originalHash = $user->password;
        $token = Password::createToken($user);
        $this->travel(61)->minutes();

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertInvalid(['email' => 'This password reset token is invalid.']);
        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_reset_token_cannot_be_used_twice(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'first-new-pass',
            'password_confirmation' => 'first-new-pass',
        ]);

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'second-new-pass',
            'password_confirmation' => 'second-new-pass',
        ]);

        $response->assertInvalid(['email' => 'This password reset token is invalid.']);
        $this->assertTrue(Hash::check('first-new-pass', $user->fresh()->password));
    }

    public function test_reset_for_unknown_email_reports_that_no_user_exists(): void
    {
        $response = $this->post('/reset-password', [
            'token' => 'any-token',
            'email' => 'nobody@example.com',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertInvalid(['email' => "We can't find a user with that email address."]);
    }

    public function test_reset_rejects_empty_payload_with_required_messages(): void
    {
        $response = $this->post('/reset-password', []);

        $response->assertInvalid([
            'token' => 'The token field is required.',
            'email' => 'The email field is required.',
            'password' => 'The password field is required.',
        ]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidResetFields(): array
    {
        return [
            'email malformed' => [['email' => 'not-an-email'], 'email', 'The email field must be a valid email address.'],
            'password shorter than 8' => [['password' => 'short12', 'password_confirmation' => 'short12'], 'password', 'The password field must be at least 8 characters.'],
            'password confirmation mismatch' => [['password_confirmation' => 'different-pass'], 'password', 'The password field confirmation does not match.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidResetFields')]
    public function test_reset_rejects_invalid_field_and_keeps_the_password(array $override, string $field, string $message): void
    {
        $user = User::factory()->create();
        $originalHash = $user->password;
        $token = Password::createToken($user);

        $response = $this->post('/reset-password', array_merge([
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ], $override));

        $response->assertInvalid([$field => $message]);
        $this->assertSame($originalHash, $user->fresh()->password);
    }
}
