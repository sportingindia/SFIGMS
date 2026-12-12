<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registration_stores_the_user_with_a_hashed_password_and_dispatches_registered(): void
    {
        Event::fake([Registered::class]);

        $this->post('/register', $this->validPayload());

        $user = User::where('email', 'new.user@example.com')->firstOrFail();
        $this->assertSame('New User', $user->name);
        $this->assertNotSame('secret-pass', $user->password);
        $this->assertTrue(Hash::check('secret-pass', $user->password));
        $this->assertNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Event::assertDispatched(Registered::class, fn (Registered $event): bool => $event->user->is($user));
    }

    public function test_registration_ignores_attributes_that_are_not_in_the_form(): void
    {
        $this->post('/register', $this->validPayload([
            'email_verified_at' => '2020-01-01 00:00:00',
            'remember_token' => 'attacker-chosen',
            'id' => 999,
        ]));

        $user = User::where('email', 'new.user@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertNotSame('attacker-chosen', $user->remember_token);
        $this->assertNotSame(999, $user->id);
    }

    public function test_registration_rejects_empty_payload_with_required_messages(): void
    {
        $response = $this->post('/register', []);

        $response->assertInvalid([
            'name' => 'The name field is required.',
            'email' => 'The email field is required.',
            'password' => 'The password field is required.',
        ]);
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidRegistrationFields(): array
    {
        $longDomain = str_repeat('a', 62).'.'.str_repeat('b', 62).'.'.str_repeat('c', 61).'.com';

        return [
            'name is not a string' => [['name' => ['x']], 'name', 'The name field must be a string.'],
            'name longer than 255' => [['name' => str_repeat('a', 256)], 'name', 'The name field must not be greater than 255 characters.'],
            'email is not a string' => [['email' => ['a@example.com']], 'email', 'The email field must be a string.'],
            'email malformed' => [['email' => 'not-an-email'], 'email', 'The email field must be a valid email address.'],
            'email has upper case' => [['email' => 'New.User@Example.com'], 'email', 'The email field must be lowercase.'],
            'email of 255 characters' => [['email' => str_repeat('x', 63).'@'.$longDomain], 'email', 'The email field must be a valid email address.'],
            'email longer than 255' => [['email' => str_repeat('x', 64).'@'.$longDomain], 'email', 'The email field must not be greater than 255 characters.'],
            'password shorter than 8' => [['password' => 'short12', 'password_confirmation' => 'short12'], 'password', 'The password field must be at least 8 characters.'],
            'password confirmation mismatch' => [['password_confirmation' => 'different-pass'], 'password', 'The password field confirmation does not match.'],
            'password confirmation missing' => [['password_confirmation' => null], 'password', 'The password field confirmation does not match.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidRegistrationFields')]
    public function test_registration_rejects_invalid_field(array $override, string $field, string $message): void
    {
        $response = $this->post('/register', $this->validPayload($override));

        $response->assertInvalid([$field => $message]);
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_registration_accepts_a_255_character_name_and_a_254_character_email(): void
    {
        $name = str_repeat('a', 255);
        $email = str_repeat('x', 63).'@'.str_repeat('a', 62).'.'.str_repeat('b', 62).'.'.str_repeat('c', 60).'.com';

        $response = $this->post('/register', $this->validPayload([
            'name' => $name,
            'email' => $email,
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ]));

        $response->assertValid();
        $this->assertSame(254, strlen($email));
        $this->assertDatabaseHas('users', ['name' => $name, 'email' => $email]);
    }

    public function test_registration_rejects_an_email_that_is_already_registered(): void
    {
        User::factory()->create(['email' => 'new.user@example.com']);

        $response = $this->post('/register', $this->validPayload());

        $response->assertInvalid(['email' => 'The email has already been taken.']);
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    public function test_registration_does_not_keep_the_password_in_old_input(): void
    {
        $response = $this->post('/register', $this->validPayload(['email' => 'not-an-email']));

        $response->assertSessionHasInput('name', 'New User');
        $response->assertSessionMissing('_old_input.password');
        $response->assertSessionMissing('_old_input.password_confirmation');
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function validPayload(array $override = []): array
    {
        return array_merge([
            'name' => 'New User',
            'email' => 'new.user@example.com',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ], $override);
    }
}
