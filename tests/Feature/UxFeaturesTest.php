<?php

namespace Tests\Feature;

use App\Livewire\Home\RecentlyViewedList;
use App\Livewire\Pages\Compare;
use App\Livewire\Pages\Discover;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Neighborhood;
use App\Models\Property;
use App\Models\User;
use App\Services\MessageService;
use App\Services\RecentlyViewed;
use App\Services\ShareImageService;
use App\Support\OpeningHours;
use App\Support\ResponseTime;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Découvrir, vus récemment, comparateur, infos du quartier,
 * délai de réponse et horaires, image de partage et lien court.
 */
class UxFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['media-library.queue_conversions_by_default' => false]);
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->client = User::factory()->client()->create();
    }

    /* ============================ 2. Découvrir ============================ */

    public function test_discover_lists_only_listings_with_a_video_and_filters(): void
    {
        $mp4 = pack('N', 24).'ftypisom'.pack('N', 512).'isomiso2'.pack('N', 16).'mdat'.str_repeat("\0", 8);
        $withVideo = Property::factory()->create(['title' => 'Villa avec vidéo', 'commune' => 'Cocody', 'price' => 200000]);
        $withVideo->addMediaFromString($mp4)->usingFileName('v.mp4')->toMediaCollection('videos');
        Property::factory()->create(['title' => 'Studio sans vidéo', 'commune' => 'Cocody']);

        $this->get('/decouvrir')->assertOk()->assertSee('Villa avec vidéo')->assertDontSee('Studio sans vidéo')
            ->assertSee('<meta name="robots" content="noindex', false);

        Livewire::withQueryParams(['commune' => 'Yopougon'])->test(Discover::class)->assertDontSee('Villa avec vidéo');
        Livewire::withQueryParams(['budget' => '100000'])->test(Discover::class)->assertDontSee('Villa avec vidéo');

        // 💬 Discuter : invité → modal de connexion ; client → conversation
        Livewire::withQueryParams([])->test(Discover::class)->call('discuss', $withVideo->id)->assertDispatched('open-auth-modal');
        Livewire::actingAs($this->client)->test(Discover::class)->call('discuss', $withVideo->id)->assertRedirect();
    }

    /* ===================== 3. Vus récemment et comparateur ===================== */

    public function test_recently_viewed_for_accounts_and_guests(): void
    {
        $a = Property::factory()->create(['title' => 'Logement A']);
        $b = Property::factory()->create(['title' => 'Logement B']);

        $this->actingAs($this->client)->get($a->url())->assertOk();
        $this->actingAs($this->client)->get($b->url())->assertOk();
        $this->assertSame([$b->id, $a->id], app(RecentlyViewed::class)->properties($this->client)->pluck('id')->all());

        // Invité : identifiants du navigateur
        auth()->logout();
        Livewire::test(RecentlyViewedList::class)->call('load', [$a->id])->assertSee('Vus récemment')->assertSee('Logement A');

        // Limite de 20 annonces
        foreach (Property::factory()->count(22)->create() as $p) {
            app(RecentlyViewed::class)->record($this->client, $p);
        }
        $this->assertSame(20, \DB::table('recently_viewed')->where('user_id', $this->client->id)->count());
    }

    public function test_compare_highlights_the_best_values(): void
    {
        $cheap = Property::factory()->create(['title' => 'Pas cher', 'price' => 100000, 'rooms' => 2, 'parking' => false]);
        $big = Property::factory()->create(['title' => 'Grand', 'price' => 300000, 'rooms' => 5, 'parking' => true]);
        $other = Property::factory()->create(['title' => 'Pas en favori']);
        $this->client->favorites()->attach([$cheap->id, $big->id]);

        $component = Livewire::actingAs($this->client)->withQueryParams(['ids' => "{$cheap->id},{$big->id},{$other->id}"])->test(Compare::class)
            ->assertSee('Pas cher')->assertSee('Grand')->assertDontSee('Pas en favori'); // uniquement ses favoris

        $rows = collect($component->instance()->rows($component->instance()->properties()))->keyBy('label');
        $this->assertSame([true, false], $rows['Loyer']['best']);
        $this->assertSame([false, true], $rows['Pièces']['best']);
        $this->assertSame([false, true], $rows['Parking']['best']);
    }

    /* ========================== 4. Le quartier ========================== */

    public function test_neighborhood_block_and_sheet_on_listing_and_landing(): void
    {
        $property = Property::factory()->create([
            'commune' => 'Cocody', 'quartier' => 'Angré', 'road_distance' => 'moins_200', 'rainy_access' => 'difficile',
            'transports' => ['gbaka', 'woro_woro'], 'nearby' => ['ecoles'],
        ]);
        Neighborhood::query()->create(['commune' => 'Cocody', 'name' => 'Angré', 'ambiance' => 'Résidentiel et calme', 'highlights' => ['Proche du goudron']]);

        $this->get($property->url())->assertOk()
            ->assertSee('Le quartier : Angré')
            ->assertSee('À moins de 200 m du goudron')
            ->assertSee('Accès difficile en saison des pluies')
            ->assertSee('Gbaka, Woro-woro')
            ->assertSee('Écoles à proximité')
            ->assertSee('Résidentiel et calme');

        $this->get('/location/cocody/angre')->assertOk()->assertSee('Résidentiel et calme')->assertSee('Proche du goudron');
    }

    /* ===================== 5. Délai de réponse et horaires ===================== */

    public function test_median_response_time_is_computed(): void
    {
        foreach ([10, 20, 30] as $minutes) {
            $conversation = Conversation::factory()->create(['user_id' => $this->client->id]);
            Message::factory()->for($conversation)->create(['sender_id' => $this->client->id, 'created_at' => now()->subHours(2)]);
            Message::factory()->for($conversation)->create(['sender_id' => $this->admin->id, 'created_at' => now()->subHours(2)->addMinutes($minutes)]);
        }

        $this->assertSame(20, ResponseTime::medianMinutes());
        $this->assertSame('Répond généralement en 20 min', ResponseTime::label());
    }

    public function test_automatic_reply_outside_opening_hours(): void
    {
        Settings::put(['agency.horaires' => [1 => ['08:00', '18:00'], 2 => ['08:00', '18:00'], 3 => ['08:00', '18:00'], 4 => ['08:00', '18:00'], 5 => ['08:00', '18:00'], 6 => null, 7 => null]]);

        $this->travelTo(now()->next('Tuesday')->setTime(21, 30));
        $this->assertFalse(OpeningHours::isOpen());
        $this->assertSame('Nous sommes fermés, nous vous répondrons demain dès 8 h.', OpeningHours::closedMessage());

        $conversation = Conversation::factory()->create(['user_id' => $this->client->id]);
        app(MessageService::class)->send($conversation, $this->client, 'Bonsoir, le logement est-il disponible ?');
        app(MessageService::class)->send($conversation, $this->client, 'Merci');

        $auto = $conversation->messages()->where('is_automatic', true)->get();
        $this->assertCount(1, $auto);                                   // une seule réponse automatique
        $this->assertStringContainsString('demain dès 8 h', $auto->first()->body);

        // Les réponses automatiques ne comptent pas dans le délai de réponse
        $this->travelTo(now()->next('Wednesday')->setTime(10, 0));
        $this->assertTrue(OpeningHours::isOpen());
        $this->assertSame('Lundi au vendredi : 8 h – 18 h', OpeningHours::summary());
    }

    /* ======================= 6. Partage et lien court ======================= */

    public function test_share_image_short_link_and_og_tags(): void
    {
        $property = Property::factory()->create(['commune' => 'Cocody', 'price' => 150000]);
        $property->addMedia(UploadedFile::fake()->image('cover.jpg', 1600, 1200))->toMediaCollection('cover');
        $property->forceFill(['offre_frais_reduits' => true])->save();

        $response = $this->get(route('properties.share-image', strtolower($property->reference)))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        [$w, $h] = getimagesizefromstring($response->getContent());
        $this->assertSame([1080, 1080], [$w, $h]);

        // Pas de régénération tant que l'annonce ne change pas
        $hash = $property->fresh()->share_image_hash;
        app(ShareImageService::class)->ensure($property->fresh());
        $this->assertSame($hash, $property->fresh()->share_image_hash);
        $property->update(['price' => 160000]);
        app(ShareImageService::class)->ensure($property->fresh());
        $this->assertNotSame($hash, $property->fresh()->share_image_hash);

        $this->get('/l/'.strtolower($property->reference))->assertRedirect($property->url().'?utm_source=whatsapp&utm_medium=partage');
        $this->get('/l/imm-9999')->assertRedirect(url('/location'));

        $this->get($property->url())->assertOk()
            ->assertSee('/partage/'.strtolower($property->reference).'.jpg', false)
            ->assertSee('<meta property="og:image:width" content="1080">', false)
            ->assertSee(rawurlencode('Regarde ce logement à Cocody'), false); // lien wa.me pré-rempli
    }
}
