<?php

use App\Jobs\NotifyExpiredIntegrations;
use App\Jobs\RunFlagEngine;
use App\Jobs\SyncCurrencies;
use App\Jobs\SyncTransactions;
use App\Models\Integration;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::job(new SyncCurrencies)->dailyAt('6:00');

Schedule::job(new NotifyExpiredIntegrations)->dailyAt('8:00');

Schedule::call(function () {
    $batches = [];
    foreach (User::all() as $user) {
        $batch = Bus::batch($user->integrations()->where('can_auto_sync', true)->get()->map(function (Integration $integration) {
            return new SyncTransactions($integration);
        }));
        $batch->add(new RunFlagEngine($user->transactions()->where('date', '>=', Carbon::now()->subDays(config('app.retro_days')))->get()));
        $batches[] = $batch;
    }

    Bus::chain($batches)->dispatch();
})->dailyAt('7:00');
