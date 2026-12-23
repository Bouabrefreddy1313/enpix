<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * IndexNow (Bing, Yandex, Seznam…) : signale une URL ajoutée, modifiée ou retirée.
 * Actif seulement en production avec INDEXNOW_KEY dans le .env (le fichier /{clé}.txt est servi par le site).
 */
class PingIndexNow implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    /** @param  list<string>  $urls */
    public function __construct(public array $urls) {}

    public static function enabled(): bool
    {
        return app()->isProduction() && filled(config('location.indexnow_key'));
    }

    public static function for(string ...$urls): void
    {
        if (self::enabled() && $urls) {
            self::dispatch(array_values(array_unique($urls)));
        }
    }

    public function handle(): void
    {
        $key = (string) config('location.indexnow_key');
        $host = parse_url(config('app.url'), PHP_URL_HOST);

        $response = Http::timeout(10)->acceptJson()->post('https://api.indexnow.org/indexnow', [
            'host' => $host,
            'key' => $key,
            'keyLocation' => url($key.'.txt'),
            'urlList' => $this->urls,
        ]);

        if ($response->failed() && $response->status() !== 429) {
            Log::warning('IndexNow : réponse '.$response->status(), ['urls' => $this->urls]);
        }
    }
}
