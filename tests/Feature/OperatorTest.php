<?php

namespace Tests\Feature;

use App\Mail\SmtpTestMail;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OperatorTest extends TestCase
{
    use RefreshDatabase;

    private function operator(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_operator' => true])->save();

        return $user;
    }

    public function test_open_registration_requires_a_successful_mail_test(): void
    {
        $operator = $this->operator();

        $this->actingAs($operator)->put('/operator', ['registration_mode' => 'open', 'workspace_creation' => 'operators'])
            ->assertSessionHasErrors('registration_mode');
        $this->assertSame('invite', app(Settings::class)->registrationMode());

        Mail::fake();
        $this->actingAs($operator)->post('/operator/test-mail')->assertStatus(303)->assertSessionHasNoErrors();
        Mail::assertSent(SmtpTestMail::class, fn ($mail) => $mail->hasTo($operator->email));

        $this->actingAs($operator)->put('/operator', ['registration_mode' => 'open', 'workspace_creation' => 'verified'])->assertStatus(303);
        app(Settings::class)->forget();
        $this->assertSame('open', app(Settings::class)->registrationMode());
        $this->assertSame('verified', app(Settings::class)->workspaceCreation());
    }

    public function test_failed_mail_test_reports_a_safe_error_code(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 1]);
        $operator = $this->operator();

        $this->actingAs($operator)->post('/operator/test-mail')->assertSessionHasErrors('mail');
        $this->assertNull(app(Settings::class)->get('mail_verified_at'));
        $this->assertDatabaseHas('deliveries', ['kind' => 'smtp_test', 'state' => 'failed']);
    }

    public function test_log_mailer_does_not_count_as_working_email(): void
    {
        config(['mail.default' => 'log']);
        $this->actingAs($this->operator())->post('/operator/test-mail')->assertSessionHas('status');
        $this->assertNull(app(Settings::class)->get('mail_verified_at'));
    }

    public function test_operator_page_shows_versions(): void
    {
        $this->actingAs($this->operator())->get('/operator')->assertOk()
            ->assertSee(PHP_VERSION)->assertSee(app()->version())->assertSee(config('starter.version'));
    }
}
