<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_login_and_register_links(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertViewIs('welcome');
        $response->assertSee(route('login'), false);
        $response->assertSee(route('register'), false);
        $response->assertDontSee(url('/dashboard'), false);
    }

    public function test_authenticated_user_sees_dashboard_link_instead_of_login_and_register(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/');

        $response->assertOk();
        $response->assertSee(url('/dashboard'), false);
        $response->assertDontSee(route('login'), false);
        $response->assertDontSee(route('register'), false);
    }
}
