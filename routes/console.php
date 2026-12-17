<?php

use App\Models\PageVisit;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

/*
|--------------------------------------------------------------------------
| Tâches planifiées (cron : * * * * * php artisan schedule:run)
|--------------------------------------------------------------------------
*/

// Statistiques : suppression des visites de plus de 12 mois (PageVisit::prunable)
Schedule::command('model:prune', ['--model' => [PageVisit::class]])
    ->dailyAt('03:15')
    ->withoutOverlapping()
    ->onOneServer();
