<?php

namespace Tests\Feature;

use App\Livewire\Pages\Home;
use App\Livewire\Pages\Search;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['media-library.queue_conversions_by_default' => false]);
        $this->seed(RoleSeeder::class);
    }

    /* ----------------------------- Accueil ----------------------------- */

    public function test_home_page_shows_featured_recent_and_communes(): void
    {
        Property::factory()->featured()->create(['title' => 'Villa vedette Riviera Golf', 'commune' => 'Cocody']);
        Property::factory()->create(['title' => 'Studio récent à Marcory', 'commune' => 'Marcory', 'is_featured' => false]);
        Property::factory()->draft()->create(['title' => 'Brouillon invisible']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeLivewire(Home::class)
            ->assertSee('Studio récent à Marcory')
            ->assertSee('wa.me/', false)
            ->assertDontSee('Brouillon invisible')
            // « Par commune » et les recherches populaires sont rendus côté serveur (liens SEO)
            ->assertSee('Location par commune')
            ->assertSee('href="'.url('/location/marcory').'"', false)
            ->assertSee('Recherches populaires')
            // « À la une » reste chargé en différé
            ->assertSeeLivewire(\App\Livewire\Home\FeaturedCarousel::class);

        \Livewire\Livewire::test(\App\Livewire\Home\FeaturedCarousel::class)
            ->assertSee('À la une')
            ->assertSee('Villa vedette Riviera Golf')
            ->assertDontSee('Studio récent à Marcory');
    }

    public function test_cards_are_loaded_without_n_plus_one(): void
    {
        foreach (Property::factory()->count(6)->create() as $property) {
            $property->addMedia(UploadedFile::fake()->image('c.jpg'))->toMediaCollection('cover');
            $property->addMedia(UploadedFile::fake()->image('i.jpg'))->toMediaCollection('images');
        }

        DB::enableQueryLog();
        $this->get(route('properties.index'))->assertOk();
        // Requêtes qui chargent des lignes "media" (has_video est une sous-requête EXISTS de la requête principale)
        $mediaLoads = collect(DB::getQueryLog())
            ->filter(fn ($q) => str_contains($q['query'], 'from "media" where "media"."model_id" in'))
            ->count();

        $this->assertSame(1, $mediaLoads, 'Les médias des cartes doivent être chargés en une seule requête.');
    }

    /* ---------------------------- Recherche ---------------------------- */

    public function test_search_filters_are_applied_and_synced_with_url(): void
    {
        Property::factory()->create(['title' => 'Appartement Cocody', 'type' => 'appartement', 'rooms' => 3, 'commune' => 'Cocody', 'price' => 300000, 'parking' => true]);
        Property::factory()->create(['title' => 'Villa Cocody chère', 'type' => 'villa', 'rooms' => 5, 'commune' => 'Cocody', 'price' => 2000000, 'parking' => false]);
        Property::factory()->create(['title' => 'Studio Songon', 'type' => 'studio', 'commune' => 'Songon', 'price' => 60000]);

        // Commune dans le chemin (/location/cocody), budget en paramètre (?loyer_max=)
        $component = Livewire::withQueryParams(['loyer_max' => '500000'])
            ->test(Search::class, ['first' => 'cocody'])
            ->assertSee('Appartement Cocody')
            ->assertDontSee('Villa Cocody chère')
            ->assertDontSee('Studio Songon')
            ->assertSee('logement à louer');

        $this->assertSame(1, $component->instance()->total);

        $component
            ->call('removeFilter', 'maxPrice')
            ->assertSee('Villa Cocody chère')
            ->set('parking', true)
            ->assertSee('Appartement Cocody')
            ->assertDontSee('Villa Cocody chère');

        // Type + pièces dans le chemin : /location/cocody/villa-5-pieces
        Livewire::withQueryParams([])->test(Search::class, ['first' => 'cocody', 'second' => 'villa-5-pieces'])
            ->assertSee('Villa Cocody chère')
            ->assertDontSee('Appartement Cocody');

        // Choisir une commune dans les filtres change de page
        Livewire::withQueryParams([])->test(Search::class)->set('communeChoice', 'songon')->assertRedirect(url('/location/songon'));
    }

    public function test_invalid_url_values_are_ignored(): void
    {
        Property::factory()->create(['title' => 'Logement visible']);

        Livewire::withQueryParams(['loyer_max' => "1 OR 1=1", 'entree_max' => 'abc', 'tri' => 'hack'])
            ->test(Search::class)
            ->assertOk()
            ->assertSee('Logement visible');
    }

    public function test_landing_pages_are_server_rendered_with_seo_content(): void
    {
        Property::factory()->count(3)->create(['commune' => 'Cocody', 'type' => 'appartement', 'rooms' => 3, 'price' => 250000]);

        $this->get('/location/cocody/appartement-3-pieces')
            ->assertOk()
            ->assertSee('<h1', false)
            ->assertSee('Appartements 3 pièces à louer à Cocody')
            ->assertSee('Questions fréquentes')
            ->assertSee('<link rel="canonical" href="'.url('/location/cocody/appartement-3-pieces').'"', false)
            ->assertSee('<meta name="robots" content="index, follow', false)
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"@type":"BreadcrumbList"', false);

        // Moins de 3 annonces et pas de texte rédigé : noindex, follow
        $this->get('/location/yopougon/studio')->assertOk()->assertSee('<meta name="robots" content="noindex, follow"', false);

        // Adresse inconnue : 301 vers la page la plus proche
        $this->get('/location/cocody/quartier-inconnu')->assertRedirect(url('/location/cocody'))->assertStatus(301);
        $this->get('/location/inconnu')->assertRedirect(url('/location'))->assertStatus(301);
    }

    public function test_infinite_scroll_has_real_pagination_links(): void
    {
        Property::factory()->count(Search::PAGE_SIZE + 5)->create();

        $this->get('/location')->assertOk()->assertSee('href="'.url('/location?page=2').'"', false);
        $this->get('/location?page=2')->assertOk()
            ->assertSee('<link rel="canonical" href="'.url('/location?page=2').'"', false)
            ->assertSee('– Page 2', false);

        Livewire::test(Search::class)
            ->assertSet('extraPages', 0)
            ->call('loadMore')
            ->assertSet('extraPages', 1)
            ->call('loadMore')
            ->assertSet('extraPages', 1)            // rien de plus à charger
            ->set('furnished', true)
            ->assertSet('extraPages', 0);           // un nouveau filtre repart du début
    }

    public function test_empty_state_is_shown(): void
    {
        Livewire::test(Search::class, ['first' => 'plateau'])
            ->assertSee('Aucun logement disponible')
            ->assertSee('Nous écrire');
    }

    /* ----------------------------- Favoris ----------------------------- */

    public function test_guest_is_asked_to_log_in_to_add_a_favorite(): void
    {
        $property = Property::factory()->create();

        Livewire::test(Search::class)
            ->call('toggleFavorite', $property->id)
            ->assertNoRedirect()
            ->assertDispatched('open-auth-modal', action: 'favorite', property_id: $property->id);

        $this->assertDatabaseCount('favorites', 0);
    }

    public function test_user_can_toggle_a_favorite(): void
    {
        $user = User::factory()->create()->assignRole(User::ROLE_CLIENT);
        $property = Property::factory()->create();

        $component = Livewire::actingAs($user)->test(Home::class)
            ->call('toggleFavorite', $property->id)
            ->assertReturned(true)
            ->assertDispatched('toast');

        $this->assertTrue($user->hasFavorited($property));

        $component->call('toggleFavorite', $property->id)->assertReturned(false);
        $this->assertFalse($user->fresh()->hasFavorited($property));
    }

    public function test_unpublished_property_cannot_be_favorited(): void
    {
        $user = User::factory()->create();
        $draft = Property::factory()->draft()->create();

        Livewire::actingAs($user)->test(Search::class)
            ->call('toggleFavorite', $draft->id)
            ->assertNotFound();
    }
}
