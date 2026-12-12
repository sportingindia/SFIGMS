<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect('/profile');
    }

    public function test_successful_update_flashes_password_updated_status(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response->assertSessionHas('status', 'password-updated');
    }

    public function test_wrong_current_password_shows_message_and_keeps_the_old_password(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'The password is incorrect.']);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_empty_payload_is_rejected_with_required_messages(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/profile')->put('/password', []);

        $response->assertSessionHasErrorsIn('updatePassword', [
            'current_password' => 'The current password field is required.',
            'password' => 'The password field is required.',
        ]);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidNewPasswords(): array
    {
        return [
            'shorter than 8' => [['password' => 'short12', 'password_confirmation' => 'short12'], 'The password field must be at least 8 characters.'],
            'confirmation mismatch' => [['password' => 'new-password', 'password_confirmation' => 'other-password'], 'The password field confirmation does not match.'],
        ];
    }

    /**
     * @param  array<string, string>  $fields
     */
    #[DataProvider('invalidNewPasswords')]
    public function test_invalid_new_password_is_rejected_and_old_password_kept(array $fields, string $message): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/profile')->put('/password', array_merge([
            'current_password' => 'password',
        ], $fields));

        $response->assertSessionHasErrorsIn('updatePassword', ['password' => $message]);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_new_password_of_exactly_8_characters_is_accepted(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'password',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('12345678', $user->fresh()->password));
    }

    public function test_update_changes_only_the_authenticated_users_password(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $otherHash = $other->password;

        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $this->assertSame($otherHash, $other->fresh()->password);
    }
}
