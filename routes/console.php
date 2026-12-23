<?php

use App\Models\BlockedEmail;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('app:record-player-rank-snapshots')
    ->daily()
    ->withoutOverlapping();

Schedule::command('model:prune', ['--model' => [BlockedEmail::class]])->daily();

Schedule::command('app:rate-waddamburo-charts')->hourly()->withoutOverlapping();

// The song database it reads updates at 15:00 UTC.
Schedule::command('app:sync-community')
    ->dailyAt('16:00')
    ->when(fn (): bool => filled(config('services.waddamburo.community_repository')))
    ->withoutOverlapping();
