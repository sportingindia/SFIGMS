<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/confirm-password');

        $response->assertStatus(200);
    }

    public function test_password_can_be_confirmed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'password',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
    }

    public function test_password_is_not_confirmed_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors();
    }

    public function test_confirmed_password_records_the_confirmation_time_and_redirects_to_dashboard(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $response->assertSessionHas('auth.password_confirmed_at', now()->getTimestamp());
    }

    public function test_confirmed_password_redirects_to_the_intended_url(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['url.intended' => route('profile.edit')])
            ->post('/confirm-password', ['password' => 'password']);

        $response->assertRedirect(route('profile.edit'));
    }

    public function test_wrong_password_shows_message_and_does_not_record_confirmation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/confirm-password')->post('/confirm-password', [
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/confirm-password');
        $response->assertInvalid(['password' => 'The provided password is incorrect.']);
        $response->assertSessionMissing('auth.password_confirmed_at');
    }

    public function test_missing_password_is_rejected_and_does_not_record_confirmation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/confirm-password', []);

        $response->assertInvalid(['password' => 'The provided password is incorrect.']);
        $response->assertSessionMissing('auth.password_confirmed_at');
    }

    public function test_another_users_password_does_not_confirm(): void
    {
        $user = User::factory()->create();
        User::factory()->create(['password' => 'other-users-pass']);

        $response = $this->actingAs($user)->post('/confirm-password', [
            'password' => 'other-users-pass',
        ]);

        $response->assertInvalid(['password' => 'The provided password is incorrect.']);
        $response->assertSessionMissing('auth.password_confirmed_at');
    }
}
