<?php

namespace Tests\Feature\Admin;

use App\Enums\DeviceType;
use App\Enums\TrafficSource;
use App\Livewire\Admin\Clients\Index as ClientsIndex;
use App\Livewire\Admin\Dashboard;
use App\Models\Conversation;
use App\Models\PageVisit;
use App\Models\Property;
use App\Models\User;
use App\Services\DashboardStats;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
        $this->travelTo(now()->setTime(14, 0));
    }

    private function visit(array $attributes = []): PageVisit
    {
        return PageVisit::factory()->create([
            'created_at' => now(), 'source' => TrafficSource::Direct, 'device' => DeviceType::Mobile, 'is_pwa' => false, ...$attributes,
        ]);
    }

    /* ------------------------------ Accès ------------------------------ */

    public function test_dashboard_and_clients_are_admin_only(): void
    {
        $client = User::factory()->create()->assignRole(User::ROLE_CLIENT);

        $this->actingAs($client)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($client)->get(route('admin.clients.index'))->assertForbidden();
        $this->actingAs($client)->get(route('admin.clients.export'))->assertForbidden();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Visiteurs uniques');
    }

    public function test_admin_is_redirected_to_the_dashboard_after_login(): void
    {
        \Livewire\Volt\Volt::test('auth.login')
            ->set('form.identifier', $this->admin->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertRedirect(route('admin.dashboard', absolute: false));
    }

    /* ------------------------------- KPI ------------------------------- */

    public function test_kpis_compare_with_the_previous_period(): void
    {
        // Période 7 jours : 3 visiteurs (4 pages vues) contre 2 visiteurs la semaine précédente
        $this->visit(['visitor_id' => 'a']);
        $this->visit(['visitor_id' => 'a']);
        $this->visit(['visitor_id' => 'b']);
        $this->visit(['visitor_id' => 'c', 'created_at' => now()->subDays(6)]);
        $this->visit(['visitor_id' => 'x', 'created_at' => now()->subDays(8)]);
        $this->visit(['visitor_id' => 'y', 'created_at' => now()->subDays(10)]);

        Conversation::factory()->count(2)->create(['admin_unread_count' => 3]);

        $kpis = collect(DashboardStats::for('7j')->kpis())->keyBy('key');

        $this->assertSame(3, $kpis['visitors']['value']);
        $this->assertSame(50.0, $kpis['visitors']['change']);   // 3 vs 2 → +50 %
        $this->assertSame(4, $kpis['views']['value']);
        $this->assertSame(100.0, $kpis['views']['change']);     // 4 vs 2
        $this->assertSame(2, $kpis['conversations']['value']);
        $this->assertNull($kpis['conversations']['change']);    // rien avant → "Nouveau"
        $this->assertSame(6, $kpis['unread']['value']);         // instantané
    }

    public function test_aggregates_are_cached_for_ten_minutes(): void
    {
        $this->visit();
        $stats = DashboardStats::for('7j');
        $this->assertSame(1, $stats->totals()['views']);

        $this->visit();
        $this->assertSame(1, DashboardStats::for('7j')->totals()['views']); // valeur en cache

        $this->travel(11)->minutes();
        $this->assertSame(2, DashboardStats::for('7j')->totals()['views']);
    }

    /* ---------------------------- Graphiques ---------------------------- */

    public function test_series_fill_empty_days_and_granularity_follows_the_period(): void
    {
        $this->visit(['created_at' => now()->subDays(2)]);
        $this->visit(['created_at' => now()]);

        $series = DashboardStats::for('7j')->visitsSeries();
        $this->assertCount(7, $series['labels']);
        $this->assertSame([0, 0, 0, 0, 1, 0, 1], $series['views']);

        $this->assertSame('hour', DashboardStats::for('aujourdhui')->granularity());
        $this->assertCount(24, DashboardStats::for('aujourdhui')->visitsSeries()['labels']);
        $this->assertSame('month', DashboardStats::for('12m')->granularity());
        $this->assertCount(12, DashboardStats::for('12m')->visitsSeries()['labels']);
    }

    public function test_sources_devices_and_peak_hours(): void
    {
        $this->visit(['visitor_id' => '1', 'source' => TrafficSource::Whatsapp, 'device' => DeviceType::Mobile, 'created_at' => now()->setTime(20, 5)]);
        $this->visit(['visitor_id' => '2', 'source' => TrafficSource::Whatsapp, 'device' => DeviceType::Desktop, 'created_at' => now()->setTime(20, 30)]);
        $this->visit(['visitor_id' => '3', 'source' => TrafficSource::Facebook, 'device' => DeviceType::Mobile, 'is_pwa' => true, 'created_at' => now()->setTime(9, 0)]);

        $stats = DashboardStats::for('7j');

        $this->assertSame(['labels' => ['WhatsApp', 'Facebook'], 'data' => [2, 1]], $stats->sources());
        $this->assertSame([2, 0, 1], $stats->devices()['data']); // mobile, tablette, ordinateur
        $this->assertSame(1, $stats->devices()['pwa']);
        $this->assertSame(2, $stats->peakHours()['data'][20]);
        $this->assertSame(1, $stats->peakHours()['data'][9]);
    }

    /* --------------------------- Classements --------------------------- */

    public function test_top_properties_with_contact_rate_communes_and_types(): void
    {
        $villa = Property::factory()->create(['title' => 'Villa Cocody', 'commune' => 'Cocody', 'type' => 'villa']);
        $studio = Property::factory()->create(['title' => 'Studio Marcory', 'commune' => 'Marcory', 'type' => 'studio']);

        foreach (range(1, 10) as $i) {
            $this->visit(['property_id' => $villa->id]);
        }
        foreach (range(1, 4) as $i) {
            $this->visit(['property_id' => $studio->id]);
        }
        Conversation::factory()->create(['property_id' => $villa->id]);

        $stats = DashboardStats::for('30j');
        $top = $stats->topProperties();

        $this->assertSame('Villa Cocody', $top[0]['property']->title);
        $this->assertSame(10, $top[0]['views']);
        $this->assertSame(1, $top[0]['conversations']);
        $this->assertSame(10.0, $top[0]['rate']);
        $this->assertSame([['label' => 'Cocody', 'total' => 10], ['label' => 'Marcory', 'total' => 4]], $stats->topCommunes());
        $this->assertSame('Villa', $stats->topTypes()[0]['label']);
    }

    public function test_period_selector_and_custom_range(): void
    {
        Livewire::actingAs($this->admin)->test(Dashboard::class)
            ->assertSet('period', '30j')
            ->call('setPeriod', '12m')->assertSet('period', '12m')
            ->call('setPeriod', 'perso')
            ->assertSet('start', now()->subDays(29)->toDateString())
            ->set('start', now()->subDays(3)->toDateString())
            ->set('end', now()->toDateString())
            ->assertOk();

        $custom = DashboardStats::for('perso', now()->subDays(3)->toDateString(), now()->toDateString());
        $this->assertSame(4, count($custom->visitsSeries()['labels']));
        $this->assertSame(4, (int) $custom->previous()->from->diffInDays($custom->previous()->to) + 1);
    }

    /* ------------------------------ Clients ------------------------------ */

    public function test_clients_list_and_search(): void
    {
        User::factory()->create(['name' => 'Aya Kouamé', 'phone' => '+2250708123456'])->assignRole(User::ROLE_CLIENT);
        User::factory()->create(['name' => 'Koffi Yao'])->assignRole(User::ROLE_CLIENT);

        Livewire::actingAs($this->admin)->test(ClientsIndex::class)
            ->assertSee('Aya Kouamé')->assertSee('Koffi Yao')
            ->assertDontSee($this->admin->email)          // l'admin n'est pas un client
            ->set('search', '0708')->assertSee('Aya Kouamé')->assertDontSee('Koffi Yao');
    }

    public function test_clients_csv_export_is_excel_friendly_and_safe(): void
    {
        $client = User::factory()->create(['name' => '=HYPERLINK("http://x")', 'phone' => '+2250102030405'])->assignRole(User::ROLE_CLIENT);
        Conversation::factory()->count(2)->create(['user_id' => $client->id]);

        $response = $this->actingAs($this->admin)->get(route('admin.clients.export'))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);                         // BOM UTF-8
        $this->assertStringContainsString('Nom;Téléphone;E-mail', $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"http://x\"\")\"", $csv); // formule neutralisée
        $this->assertStringContainsString(';2;', $csv);                               // 2 conversations
        $this->assertStringContainsString('attachment; filename=clients-'.now()->format('Y-m-d').'.csv', $response->headers->get('content-disposition'));
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }
}
