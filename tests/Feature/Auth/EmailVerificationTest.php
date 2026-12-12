<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_with_invalid_hash_returns_403(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get($this->verificationUrl($user->id, sha1('wrong-email')));

        $response->assertForbidden();
    }

    public function test_verification_link_of_another_user_returns_403_and_verifies_nobody(): void
    {
        $owner = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        $response = $this->actingAs($other)->get($this->verificationUrl($owner->id, sha1($owner->email)));

        $response->assertForbidden();
        $this->assertFalse($owner->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_expired_verification_link_returns_403(): void
    {
        $this->freezeTime();
        $user = User::factory()->unverified()->create();
        $url = $this->verificationUrl($user->id, sha1($user->email));
        $this->travel(61)->minutes();

        $response = $this->actingAs($user)->get($url);

        $response->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_link_with_tampered_signature_returns_403(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->verificationUrl($user->id, sha1($user->email)).'tampered';

        $response = $this->actingAs($user)->get($url);

        $response->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_unsigned_verification_link_returns_403(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get("/verify-email/{$user->id}/".sha1($user->email));

        $response->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_already_verified_user_is_redirected_without_dispatching_verified(): void
    {
        $user = User::factory()->create();
        $verifiedAt = $user->email_verified_at->toDateTimeString();
        Event::fake([Verified::class]);

        $response = $this->actingAs($user)->get($this->verificationUrl($user->id, sha1($user->email)));

        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        $this->assertSame($verifiedAt, $user->fresh()->email_verified_at->toDateTimeString());
        Event::assertNotDispatched(Verified::class);
    }

    public function test_verification_link_is_throttled_after_six_requests_per_minute(): void
    {
        $user = User::factory()->create();
        $url = $this->verificationUrl($user->id, sha1($user->email));
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->get($url)->assertRedirect();
        }

        $response = $this->actingAs($user)->get($url);

        $response->assertTooManyRequests();
    }

    public function test_verification_prompt_redirects_verified_user_to_dashboard(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_resend_sends_a_verification_notification_to_unverified_user(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->from('/verify-email')->post('/email/verification-notification');

        $response->assertRedirect('/verify-email');
        $response->assertSessionHas('status', 'verification-link-sent');
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_resend_redirects_verified_user_to_dashboard_without_sending(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/email/verification-notification');

        $response->assertRedirect(route('dashboard', absolute: false));
        Notification::assertNothingSent();
    }

    public function test_resend_is_throttled_after_six_requests_per_minute(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post('/email/verification-notification');
        }

        $response = $this->actingAs($user)->post('/email/verification-notification');

        $response->assertTooManyRequests();
        Notification::assertSentToTimes($user, VerifyEmail::class, 6);
    }

    public function test_verification_email_link_verifies_the_user(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->post('/email/verification-notification');
        $link = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$link): bool {
            $link = $notification->toMail($user)->actionUrl;

            return true;
        });

        $this->actingAs($user)->get($link);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    private function verificationUrl(int $id, string $hash): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $id, 'hash' => $hash]
        );
    }
}
