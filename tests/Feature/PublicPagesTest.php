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
        Property::factory()->featured()->create(['title' => 'Villa vedette Riviera Golf', 'commune' => 'Riviera']);
        Property::factory()->create(['title' => 'Studio récent à Marcory', 'commune' => 'Marcory', 'is_featured' => false]);
        Property::factory()->draft()->create(['title' => 'Brouillon invisible']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeLivewire(Home::class)
            ->assertSee('Studio récent à Marcory')
            ->assertSee('wa.me/', false)
            ->assertDontSee('Brouillon invisible')
            // "À la une" et "Par commune" sont chargés en différé (squelettes dans la page initiale)
            ->assertSeeLivewire(\App\Livewire\Home\FeaturedCarousel::class)
            ->assertSeeLivewire(\App\Livewire\Home\CommuneGrid::class);

        \Livewire\Livewire::test(\App\Livewire\Home\FeaturedCarousel::class)
            ->assertSee('À la une')
            ->assertSee('Villa vedette Riviera Golf')
            ->assertDontSee('Studio récent à Marcory');

        \Livewire\Livewire::test(\App\Livewire\Home\CommuneGrid::class)
            ->assertSee('Par commune')
            ->assertSee('Riviera')
            ->assertSee('Marcory');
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
        Property::factory()->forRent()->create(['title' => 'Appartement Cocody', 'type' => 'appartement', 'commune' => 'Cocody', 'price' => 300000, 'bedrooms' => 2]);
        Property::factory()->forRent()->create(['title' => 'Villa Cocody chère', 'type' => 'villa', 'commune' => 'Cocody', 'price' => 2000000, 'bedrooms' => 5]);
        Property::factory()->forSale()->create(['title' => 'Terrain Songon', 'type' => 'terrain', 'commune' => 'Songon', 'price' => 15000000, 'bedrooms' => 0]);

        $component = Livewire::withQueryParams(['transaction' => 'location', 'commune' => 'Cocody', 'prix_max' => '500000'])
            ->test(Search::class)
            ->assertSet('commune', 'Cocody')
            ->assertSee('Appartement Cocody')
            ->assertDontSee('Villa Cocody chère')
            ->assertDontSee('Terrain Songon')
            ->assertSee('bien trouvé');

        $this->assertSame(1, $component->instance()->total);

        $component
            ->call('removeFilter', 'maxPrice')
            ->assertSee('Villa Cocody chère')
            ->set('bedrooms', '4')                 // 4 = "4 et plus"
            ->assertSee('Villa Cocody chère')
            ->assertDontSee('Appartement Cocody')
            ->set('bedrooms', '2')                 // exact
            ->assertSee('Appartement Cocody')
            ->assertDontSee('Villa Cocody chère');
    }

    public function test_invalid_url_values_are_ignored(): void
    {
        Property::factory()->create(['title' => 'Bien visible']);

        Livewire::withQueryParams(['type' => 'chateau', 'commune' => "Cocody' OR 1=1", 'chambres' => '99', 'tri' => 'hack'])
            ->test(Search::class)
            ->assertOk()
            ->assertSee('Bien visible');
    }

    public function test_infinite_scroll_loads_more_results(): void
    {
        Property::factory()->count(Search::PAGE_SIZE + 5)->create();

        Livewire::test(Search::class)
            ->assertSet('perPage', Search::PAGE_SIZE)
            ->assertSee('Afficher plus')
            ->call('loadMore')
            ->assertSet('perPage', Search::PAGE_SIZE * 2)
            ->assertDontSee('Afficher plus')
            ->call('loadMore')
            ->assertSet('perPage', Search::PAGE_SIZE * 2) // rien de plus à charger
            ->set('type', 'villa')
            ->assertSet('perPage', Search::PAGE_SIZE);   // un nouveau filtre repart du début
    }

    public function test_empty_state_is_shown(): void
    {
        Livewire::withQueryParams(['commune' => 'Plateau'])
            ->test(Search::class)
            ->assertSee('Aucun bien ne correspond')
            ->assertSee('Réinitialiser les filtres');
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
