<?php

namespace Database\Factories;

use App\Enums\DeviceType;
use App\Enums\TrafficSource;
use App\Models\PageVisit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\PageVisit>
 */
class PageVisitFactory extends Factory
{
    public function definition(): array
    {
        // Distribution réaliste pour un site immobilier ivoirien : majorité mobile, forte part WhatsApp/Facebook
        $device = fake()->randomElement([
            DeviceType::Mobile, DeviceType::Mobile, DeviceType::Mobile, DeviceType::Mobile,
            DeviceType::Mobile, DeviceType::Mobile, DeviceType::Desktop, DeviceType::Desktop, DeviceType::Tablette,
        ]);

        $source = fake()->randomElement([
            TrafficSource::Direct, TrafficSource::Direct, TrafficSource::Whatsapp, TrafficSource::Whatsapp,
            TrafficSource::Facebook, TrafficSource::Facebook, TrafficSource::Google, TrafficSource::Instagram, TrafficSource::Autre,
        ]);

        $referrers = [
            'direct' => null,
            'whatsapp' => 'https://l.wl.co/',
            'facebook' => 'https://m.facebook.com/',
            'google' => 'https://www.google.com/',
            'instagram' => 'https://l.instagram.com/',
            'autre' => 'https://www.bing.com/',
        ];

        [$os, $browser] = match ($device) {
            DeviceType::Desktop => fake()->randomElement([['Windows', 'Chrome'], ['Windows', 'Edge'], ['OS X', 'Safari'], ['Windows', 'Firefox']]),
            DeviceType::Tablette => fake()->randomElement([['iOS', 'Safari'], ['AndroidOS', 'Chrome']]),
            DeviceType::Mobile => fake()->randomElement([['AndroidOS', 'Chrome'], ['AndroidOS', 'Chrome'], ['AndroidOS', 'Opera'], ['iOS', 'Safari']]),
        };

        return [
            'visitor_id' => (string) Str::uuid(),
            'user_id' => null,
            'property_id' => null,
            'url' => url('/'),
            'route_name' => 'home',
            'referrer' => $referrers[$source->value],
            'source' => $source,
            'device' => $device,
            'browser' => $browser,
            'os' => $os,
            'ip_hash' => PageVisit::hashIp(fake()->ipv4()),
            'is_pwa' => $device === DeviceType::Mobile && fake()->boolean(15),
            'created_at' => fake()->dateTimeBetween('-30 days'),
        ];
    }
}
