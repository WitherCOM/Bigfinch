<?php

namespace App\Jobs;

use App\Mail\IntegrationExpiredMail;
use App\Models\Integration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class NotifyExpiredIntegrations implements ShouldQueue
{
    use Queueable;

    /**
     * Mail the owners of integrations that expired since the previous daily run.
     */
    public function handle(): void
    {
        Integration::query()
            ->with('user')
            ->where('expires_at', '<=', now())
            ->where('expires_at', '>', now()->subDay())
            ->get()
            ->each(function (Integration $integration): void {
                if ($integration->user?->email === null) {
                    return;
                }

                Mail::to($integration->user->email)->send(new IntegrationExpiredMail($integration));
            });
    }
}
