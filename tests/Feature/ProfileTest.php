<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_profile_page_shows_the_authenticated_users_own_details(): void
    {
        $user = User::factory()->create(['name' => 'Own Name', 'email' => 'own@example.com']);
        User::factory()->create(['name' => 'Other Name', 'email' => 'other@example.com']);

        $response = $this->actingAs($user)->get('/profile');

        $response->assertOk();
        $response->assertViewHas('user', fn (User $viewUser): bool => $viewUser->is($user));
        $response->assertSee('own@example.com');
        $response->assertDontSee('other@example.com');
    }

    public function test_profile_page_escapes_the_user_name(): void
    {
        $user = User::factory()->create(['name' => "O'Reilly <script>alert('xss')</script>"]);

        $response = $this->actingAs($user)->get('/profile');

        $response->assertOk();
        $response->assertSee('&lt;script&gt;', false);
        $response->assertDontSee("<script>alert('xss')</script>", false);
    }

    public function test_profile_update_flashes_profile_updated_status(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => 'Changed Name',
            'email' => $user->email,
        ]);

        $response->assertSessionHas('status', 'profile-updated');
    }

    public function test_profile_update_rejects_empty_payload_with_required_messages(): void
    {
        $user = User::factory()->create(['name' => 'Original Name']);

        $response = $this->actingAs($user)->patch('/profile', []);

        $response->assertInvalid([
            'name' => 'The name field is required.',
            'email' => 'The email field is required.',
        ]);
        $this->assertSame('Original Name', $user->fresh()->name);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidProfileFields(): array
    {
        return [
            'name is not a string' => [['name' => ['x']], 'name', 'The name field must be a string.'],
            'name longer than 255' => [['name' => str_repeat('a', 256)], 'name', 'The name field must not be greater than 255 characters.'],
            'email is not a string' => [['email' => ['a@example.com']], 'email', 'The email field must be a string.'],
            'email malformed' => [['email' => 'not-an-email'], 'email', 'The email field must be a valid email address.'],
            'email has upper case' => [['email' => 'Changed@Example.com'], 'email', 'The email field must be lowercase.'],
            'email longer than 255' => [['email' => str_repeat('x', 64).'@'.str_repeat('a', 62).'.'.str_repeat('b', 62).'.'.str_repeat('c', 61).'.com'], 'email', 'The email field must not be greater than 255 characters.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidProfileFields')]
    public function test_profile_update_rejects_invalid_field_and_changes_nothing(array $override, string $field, string $message): void
    {
        $user = User::factory()->create(['name' => 'Original Name', 'email' => 'original@example.com']);

        $response = $this->actingAs($user)->patch('/profile', array_merge([
            'name' => 'Changed Name',
            'email' => 'changed@example.com',
        ], $override));

        $response->assertInvalid([$field => $message]);
        $user->refresh();
        $this->assertSame('Original Name', $user->name);
        $this->assertSame('original@example.com', $user->email);
    }

    public function test_profile_update_accepts_a_255_character_name(): void
    {
        $user = User::factory()->create();
        $name = str_repeat('a', 255);

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => $name,
            'email' => $user->email,
        ]);

        $response->assertValid();
        $this->assertSame($name, $user->fresh()->name);
    }

    public function test_profile_update_rejects_an_email_belonging_to_another_user(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.com']);
        $other = User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'email' => 'taken@example.com',
        ]);

        $response->assertInvalid(['email' => 'The email has already been taken.']);
        $this->assertSame('mine@example.com', $user->fresh()->email);
        $this->assertSame('taken@example.com', $other->fresh()->email);
    }

    public function test_profile_update_ignores_attributes_that_are_not_in_the_form(): void
    {
        $user = User::factory()->unverified()->create();
        $originalHash = $user->password;
        $otherUser = User::factory()->create(['name' => 'Other Name']);

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Changed Name',
            'email' => $user->email,
            'email_verified_at' => '2020-01-01 00:00:00',
            'password' => 'attacker-pass',
            'remember_token' => 'attacker-chosen',
            'id' => $otherUser->id,
        ]);

        $user->refresh();
        $this->assertSame('Changed Name', $user->name);
        $this->assertNull($user->email_verified_at);
        $this->assertSame($originalHash, $user->password);
        $this->assertNotSame('attacker-chosen', $user->remember_token);
        $this->assertSame('Other Name', $otherUser->fresh()->name);
    }

    public function test_profile_update_changes_only_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create(['name' => 'Other Name', 'email' => 'other@example.com']);

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Changed Name',
            'email' => 'changed@example.com',
        ]);

        $other->refresh();
        $this->assertSame('Other Name', $other->name);
        $this->assertSame('other@example.com', $other->email);
    }

    public function test_account_deletion_requires_a_password(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/profile')->delete('/profile', []);

        $response->assertSessionHasErrorsIn('userDeletion', ['password' => 'The password field is required.']);
        $this->assertModelExists($user);
        $this->assertAuthenticatedAs($user);
    }

    public function test_account_deletion_with_wrong_password_shows_message(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/profile')->delete('/profile', [
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrorsIn('userDeletion', ['password' => 'The password is incorrect.']);
        $this->assertModelExists($user);
    }

    public function test_account_deletion_removes_only_the_authenticated_user_and_invalidates_the_session(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user)->withSession(['secret' => 'value']);
        $tokenBefore = session()->token();

        $response = $this->delete('/profile', ['password' => 'password']);

        $response->assertSessionMissing('secret');
        $this->assertNotSame($tokenBefore, session()->token());
        $this->assertModelMissing($user);
        $this->assertModelExists($other);
    }

    public function test_deleted_user_cannot_log_in_again(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->delete('/profile', ['password' => 'password']);

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertInvalid(['email' => 'These credentials do not match our records.']);
        $this->assertGuest();
    }
}
