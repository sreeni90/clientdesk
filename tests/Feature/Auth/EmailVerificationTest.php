<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function link(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1($user->email)]);
    }

    public function test_opening_the_link_changes_nothing_until_confirmed_by_post(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->link($user);

        $this->actingAs($user)->get($url)->assertOk()->assertSee('Confirm my email');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->actingAs($user)->post($url)->assertStatus(303)->assertRedirect(route('dashboard'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_tampered_or_foreign_links_are_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        $this->actingAs($user)->post($this->link($user).'x')->assertForbidden();
        $this->actingAs($user)->post($this->link($other))->assertNotFound();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_can_be_resent(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post('/email/verification-notification')->assertStatus(303);
        Notification::assertSentTo($user, VerifyEmail::class);
    }
}
