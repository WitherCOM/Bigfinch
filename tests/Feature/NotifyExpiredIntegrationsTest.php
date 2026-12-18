<?php

namespace Tests\Feature;

use App\Jobs\NotifyExpiredIntegrations;
use App\Mail\IntegrationExpiredMail;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotifyExpiredIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private function createIntegration(User $user, ?\DateTimeInterface $expiresAt): Integration
    {
        $integration = Integration::factory()->create(['user_id' => $user->id]);
        $integration->expires_at = $expiresAt;
        $integration->save();

        return $integration;
    }

    public function test_mail_is_sent_for_integration_that_expired_since_last_run(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $integration = $this->createIntegration($user, now()->subHours(2));

        (new NotifyExpiredIntegrations)->handle();

        Mail::assertSent(IntegrationExpiredMail::class, fn (IntegrationExpiredMail $mail) => $mail->hasTo($user->email)
            && (string) $mail->integration->id === (string) $integration->id);
    }

    public function test_no_mail_for_active_never_set_or_long_expired_integrations(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $this->createIntegration($user, now()->addDays(5));
        $this->createIntegration($user, null);
        $this->createIntegration($user, now()->subDays(3));

        (new NotifyExpiredIntegrations)->handle();

        Mail::assertNothingSent();
    }
}
