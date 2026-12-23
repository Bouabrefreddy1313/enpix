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
Schedule::command('model:prune', ['--model' => [PageVisit::class, \App\Models\OtpCode::class]])
    ->dailyAt('03:15')
    ->withoutOverlapping()
    ->onOneServer();

// File d'attente (notifications push et e-mail, miniatures des photos) : traitée chaque minute.
// Sur l'hébergement mutualisé (pas de processus permanent), UNE seule tâche cron suffit :
//   * * * * * cd /chemin/du/projet && php artisan schedule:run
// Le traitement s'arrête quand la file est vide (ou au bout de 50 s) : jamais deux en même temps.
Schedule::command('queue:work', ['--queue=otp,default', '--stop-when-empty', '--max-time=50', '--tries=3']) // file "otp" (codes de connexion) en priorité
    ->everyMinute()
    ->withoutOverlapping(5); // pas de runInBackground : sur l'hébergement mutualisé, il peut être interrompu

// SEO : sitemaps régénérés chaque nuit (ils le sont aussi dès qu'une annonce est publiée, louée ou retirée)
Schedule::command('seo:sitemap')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->onOneServer();
