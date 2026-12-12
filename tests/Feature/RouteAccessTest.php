<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RouteAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Routes in the "auth" middleware group (routes/web.php and routes/auth.php).
     *
     * @return array<string, array{string, string}>
     */
    public static function authenticatedRoutes(): array
    {
        return [
            'GET dashboard' => ['get', '/dashboard'],
            'GET profile' => ['get', '/profile'],
            'PATCH profile' => ['patch', '/profile'],
            'DELETE profile' => ['delete', '/profile'],
            'GET verify-email' => ['get', '/verify-email'],
            'GET verify-email link' => ['get', '/verify-email/1/hash'],
            'POST verification notification' => ['post', '/email/verification-notification'],
            'GET confirm-password' => ['get', '/confirm-password'],
            'POST confirm-password' => ['post', '/confirm-password'],
            'PUT password' => ['put', '/password'],
            'POST logout' => ['post', '/logout'],
        ];
    }

    /**
     * Routes in the "guest" middleware group (routes/auth.php).
     *
     * @return array<string, array{string, string}>
     */
    public static function guestOnlyRoutes(): array
    {
        return [
            'GET register' => ['get', '/register'],
            'POST register' => ['post', '/register'],
            'GET login' => ['get', '/login'],
            'POST login' => ['post', '/login'],
            'GET forgot-password' => ['get', '/forgot-password'],
            'POST forgot-password' => ['post', '/forgot-password'],
            'GET reset-password' => ['get', '/reset-password/some-token'],
            'POST reset-password' => ['post', '/reset-password'],
        ];
    }

    #[DataProvider('authenticatedRoutes')]
    public function test_guest_is_redirected_to_login_from_authenticated_route(string $method, string $uri): void
    {
        $response = $this->{$method}($uri);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[DataProvider('guestOnlyRoutes')]
    public function test_authenticated_user_is_redirected_to_dashboard_from_guest_route(string $method, string $uri): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->{$method}($uri);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_authenticated_user_cannot_register_another_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/register', [
            'name' => 'Second Account',
            'email' => 'second@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_rejects_get_requests_with_405(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/logout');

        $response->assertMethodNotAllowed();
        $this->assertAuthenticatedAs($user);
    }
}
