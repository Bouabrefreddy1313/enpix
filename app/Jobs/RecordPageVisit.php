<?php

namespace App\Jobs;

use App\Enums\DeviceType;
use App\Enums\TrafficSource;
use App\Models\PageVisit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Jenssegers\Agent\Agent;

/**
 * Enregistre une page vue en arrière-plan (analyse du user-agent comprise)
 * pour ne pas ralentir l'affichage du site.
 */
class RecordPageVisit implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param  array<string, mixed>  $data  préparé par App\Http\Middleware\TrackVisit */
    public function __construct(public array $data) {}

    public function handle(): void
    {
        $agent = new Agent;
        $agent->setUserAgent((string) ($this->data['user_agent'] ?? ''));

        $device = match (true) {
            $agent->isTablet() => DeviceType::Tablette,
            $agent->isMobile() => DeviceType::Mobile,
            default => DeviceType::Desktop,
        };

        PageVisit::query()->create([
            'visitor_id' => $this->data['visitor_id'],
            'user_id' => $this->data['user_id'] ?? null,
            'property_id' => $this->data['property_id'] ?? null,
            'url' => $this->data['url'],
            'route_name' => $this->data['route_name'] ?? null,
            'referrer' => $this->data['referrer'] ?? null,
            'source' => TrafficSource::tryFrom((string) ($this->data['source'] ?? '')) ?? TrafficSource::Direct,
            'device' => $device,
            'browser' => substr((string) ($agent->browser() ?: 'Autre'), 0, 50),
            'os' => substr((string) ($agent->platform() ?: 'Autre'), 0, 50),
            'ip_hash' => $this->data['ip_hash'] ?? null,
            'is_pwa' => (bool) ($this->data['is_pwa'] ?? false),
            'created_at' => $this->data['created_at'] ?? now(),
        ]);
    }
}
