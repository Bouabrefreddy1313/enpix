<?php

namespace Tests\Feature;

use App\Enums\DeviceType;
use App\Enums\TrafficSource;
use App\Jobs\RecordPageVisit;
use App\Models\PageVisit;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VisitTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    private const DESKTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_a_public_page_view_is_recorded_with_device_and_property(): void
    {
        $property = Property::factory()->create();

        $this->withHeader('User-Agent', self::IPHONE)->get(route('properties.show', $property))->assertOk();

        $visit = PageVisit::sole();
        $this->assertSame($property->id, $visit->property_id);
        $this->assertSame('properties.show', $visit->route_name);
        $this->assertSame(DeviceType::Mobile, $visit->device);
        $this->assertSame(TrafficSource::Direct, $visit->source);
        $this->assertSame('iOS', $visit->os);
        $this->assertNotNull($visit->ip_hash);
        $this->assertSame(64, strlen($visit->ip_hash));           // sha256, jamais l'IP en clair
        $this->assertNotSame('127.0.0.1', $visit->ip_hash);
    }

    public function test_recording_runs_after_the_response_without_blocking(): void
    {
        Queue::fake();

        $this->withHeader('User-Agent', self::DESKTOP)->get(route('home'))->assertOk();

        // Aucun job mis en file d'attente pendant la requête : l'écriture a lieu dans TrackVisit::terminate()
        Queue::assertNothingPushed();
        $this->assertSame('home', PageVisit::sole()->route_name);
    }

    public function test_unique_visitors_are_identified_by_the_visitor_cookie(): void
    {
        $visitor = '2c1f5f3e-5b6a-4f8e-9c2d-7a1b3c4d5e6f';

        $this->withCookie('visitor_id', $visitor)->withHeader('User-Agent', self::DESKTOP)->get(route('home'));
        $this->withCookie('visitor_id', $visitor)->withHeader('User-Agent', self::DESKTOP)->get(route('properties.index'));

        $this->assertSame(2, PageVisit::count());
        $this->assertSame(1, PageVisit::distinct()->count('visitor_id'));
        $this->assertSame($visitor, PageVisit::first()->visitor_id);
    }

    public function test_source_comes_from_referrer_or_utm_and_is_kept_for_the_session(): void
    {
        $this->withHeaders(['User-Agent' => self::IPHONE, 'Referer' => 'https://l.facebook.com/l.php?u=x'])->get(route('home'));
        // Navigation interne : le referrer est le site lui-même → la source de la session est conservée
        $this->withHeaders(['User-Agent' => self::IPHONE, 'Referer' => route('home')])->get(route('properties.index'));
        $this->withHeader('User-Agent', self::IPHONE)->get(route('home', ['utm_source' => 'whatsapp']));

        $this->assertSame(
            [TrafficSource::Facebook, TrafficSource::Facebook, TrafficSource::Whatsapp],
            PageVisit::orderBy('id')->get()->pluck('source')->all(),
        );
        $this->assertNull(PageVisit::orderBy('id')->skip(1)->first()->referrer); // referrer interne non stocké
    }

    public function test_installed_app_is_detected(): void
    {
        $this->withHeader('User-Agent', self::IPHONE)->get(route('home', ['source' => 'pwa']));
        $this->withHeader('User-Agent', self::IPHONE)->get(route('properties.index'));   // même session
        $this->withCookie('immo_pwa', '1')->withHeader('User-Agent', self::IPHONE)->get(route('properties.index'));

        $this->assertSame(3, PageVisit::where('is_pwa', true)->count());
    }

    public function test_bots_admins_and_non_get_requests_are_ignored(): void
    {
        $this->withHeader('User-Agent', 'Googlebot/2.1 (+http://www.google.com/bot.html)')->get(route('home'));
        $this->withHeader('User-Agent', 'facebookexternalhit/1.1')->get(route('home'));
        $this->withHeader('User-Agent', '')->get(route('home'));

        $admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
        $this->actingAs($admin)->withHeader('User-Agent', self::DESKTOP)->get(route('home'));

        $this->assertDatabaseCount('page_visits', 0);
    }

    public function test_prefetch_and_not_found_pages_are_ignored(): void
    {
        $this->withHeaders(['User-Agent' => self::DESKTOP, 'Sec-Purpose' => 'prefetch'])->get(route('home'));
        $this->withHeader('User-Agent', self::DESKTOP)->get('/annonces/bien-inexistant')->assertNotFound();

        $this->assertDatabaseCount('page_visits', 0);
    }

    public function test_visits_older_than_12_months_are_pruned(): void
    {
        PageVisit::factory()->create(['created_at' => now()->subMonths(13)]);
        $recent = PageVisit::factory()->create(['created_at' => now()->subMonths(11)]);

        Artisan::call('model:prune', ['--model' => [PageVisit::class]]);

        $this->assertSame([$recent->id], PageVisit::pluck('id')->all());
    }
}
