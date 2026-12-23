<?php

namespace Tests\Feature;

use App\Enums\PropertyStatus;
use App\Livewire\Auth\AuthModal;
use App\Livewire\Pages\PropertyShow;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PropertyShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['media-library.queue_conversions_by_default' => false]);
        $this->seed(RoleSeeder::class);
    }

    private function property(array $attributes = []): Property
    {
        $property = Property::factory()->create([
            'title' => 'Villa 5 pièces à Riviera Golf',
            'type' => 'villa',
            'rooms' => 5,
            'price' => 1500000,
            'commune' => 'Cocody',
            'quartier' => 'Riviera Golf',
            'latitude' => 5.37,
            'longitude' => -3.95,
            'description' => "Superbe villa avec piscine.\nQuartier calme.",
            ...$attributes,
        ]);
        $property->addMedia(UploadedFile::fake()->image('cover.jpg', 1600, 1200))->toMediaCollection('cover');
        $property->addMedia(UploadedFile::fake()->image('salon.jpg', 1600, 1200))->toMediaCollection('images');

        return $property;
    }

    /* ----------------------------- Affichage ----------------------------- */

    public function test_page_displays_property_details_map_and_seo(): void
    {
        $property = $this->property();

        $response = $this->get(route('properties.show', $property))
            ->assertOk()
            ->assertSee('Villa 5 pièces à Riviera Golf')
            ->assertSee($property->reference)
            ->assertSee('Caractéristiques')
            ->assertSee('openstreetmap.org/export/embed.html', false)
            // Open Graph : titre, prix et image JPEG 1200×630
            ->assertSee('<title>Villa 5 pièces à louer Cocody – 1 500 000 FCFA | EnPix</title>', false)
            ->assertSee('<meta property="og:title" content="Villa 5 pièces à louer Cocody', false)
            ->assertSee('/partage/'.strtolower($property->reference).'.jpg', false) // image de partage 1080 × 1080
            ->assertSee('<link rel="canonical" href="'.route('properties.show', $property).'">', false)
            ->assertSee('<html lang="fr-CI"', false)
            ->assertSee('"@type":"RealEstateListing"', false)
            ->assertSee('"@type":"SingleFamilyResidence"', false)
            ->assertSee('"priceCurrency":"XOF"', false)
            ->assertSee('"businessFunction":"http://purl.org/goodrelations/v1#LeaseOut"', false)
            ->assertSee('"availability":"https://schema.org/InStock"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            // Maillage interne : commune, type, type + pièces
            ->assertSee('href="'.url('/location/cocody').'"', false)
            ->assertSee('href="'.url('/location/cocody/villa-5-pieces').'"', false);

        $this->assertStringStartsWith(url('/annonce/villa-5-pieces-cocody-riviera-golf-imm-'), route('properties.show', $property));

        // Chaque bloc JSON-LD est du JSON valide
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $response->getContent(), $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $json) {
            $this->assertIsArray(json_decode($json, true), 'JSON-LD invalide : '.$json);
        }

        // Mode immersif : en-tête et barre d'onglets masqués sur mobile (attribut lu par le CSS)
        $response->assertSee('data-immersive', false);
    }

    public function test_drafts_are_hidden_from_visitors_but_previewable_by_admin(): void
    {
        $draft = Property::factory()->draft()->create();

        // Jamais publiée : 410 (et jamais de 404)
        $this->get(route('properties.show', $draft))->assertStatus(410);

        $admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
        $this->actingAs($admin)->get(route('properties.show', $draft))->assertOk()->assertSee('aperçu visible uniquement');
    }

    public function test_unpublished_listings_are_gone_or_redirected_never_404(): void
    {
        // Jamais publiées : 410 Gone
        foreach ([PropertyStatus::EnAttente, PropertyStatus::Refuse, PropertyStatus::ACorriger, PropertyStatus::Brouillon] as $status) {
            $property = Property::factory()->create(['status' => $status, 'published_at' => null]);
            $this->get(route('properties.show', $property))->assertStatus(410);
        }

        // Déjà publiée puis archivée ou supprimée : 301 vers la page commune / type
        $archived = Property::factory()->archived()->create(['commune' => 'Cocody', 'type' => 'appartement', 'published_at' => now()->subMonth()]);
        $this->get(route('properties.show', $archived))->assertStatus(301)->assertRedirect(url('/location/cocody/appartement'));

        $deleted = Property::factory()->create(['commune' => 'Marcory', 'type' => 'studio']);
        $url = route('properties.show', $deleted);
        $deleted->delete();
        $this->get($url)->assertStatus(301)->assertRedirect(url('/location/marcory/studio'));

        // Adresse inconnue : 301 vers /location
        $this->get('/annonce/rien-du-tout')->assertStatus(301)->assertRedirect(url('/location'));

        $this->get(route('properties.show', $this->property()))->assertOk();
    }

    public function test_rented_listing_stays_online_60_days_then_redirects(): void
    {
        $rented = $this->property(['status' => PropertyStatus::Loue]);
        $this->assertNotNull($rented->fresh()->rented_at);

        $this->get(route('properties.show', $rented))
            ->assertOk()
            ->assertSee('Ce logement a été loué')
            ->assertSee('<meta name="robots" content="noindex, follow"', false)
            ->assertSee('"availability":"https://schema.org/SoldOut"', false)
            ->assertSeeLivewire(\App\Livewire\Property\SimilarProperties::class);

        // Hors du sitemap
        $this->get('/sitemaps/annonces.xml')->assertOk()->assertDontSee(route('properties.show', $rented));

        // Au-delà de 60 jours : 301 vers la page commune / type
        $rented->forceFill(['rented_at' => now()->subDays(61)])->saveQuietly();
        $this->get(route('properties.show', $rented))->assertStatus(301)->assertRedirect(url('/location/cocody/villa'));
    }

    public function test_slug_change_redirects_old_url(): void
    {
        $property = $this->property();
        $old = route('properties.show', $property);

        $property->update(['quartier' => 'Angré']);
        $new = route('properties.show', $property->fresh());

        $this->assertNotSame($old, $new);
        $this->get($old)->assertStatus(301)->assertRedirect($new);
        $this->assertDatabaseHas('redirects', ['from_path' => parse_url($old, PHP_URL_PATH), 'status_code' => 301]);
    }

    public function test_similar_properties_are_listed(): void
    {
        $property = $this->property();
        Property::factory()->create(['title' => 'Appartement voisin Riviera', 'commune' => 'Cocody']);
        Property::factory()->create(['title' => 'Logement sans rapport', 'commune' => 'Yopougon', 'type' => 'studio']);

        // Section chargée en différé à l'approche du bas de page
        $this->get(route('properties.show', $property))->assertSeeLivewire(\App\Livewire\Property\SimilarProperties::class);

        Livewire::test(\App\Livewire\Property\SimilarProperties::class, ['property' => $property])
            ->assertSee('Logements similaires')
            ->assertSee('Appartement voisin Riviera')
            ->assertDontSee('Logement sans rapport');
    }

    /* ------------------------------- Vues ------------------------------- */

    public function test_views_are_counted_once_per_visitor_per_day(): void
    {
        $property = $this->property(['views_count' => 0]);
        $visitor = '6b0f7c1e-6a8e-4d5a-9a62-1d0d7f6f2a11';

        $this->withCookie('visitor_id', $visitor)->get(route('properties.show', $property));
        $this->withCookie('visitor_id', $visitor)->get(route('properties.show', $property));
        $this->assertSame(1, $property->fresh()->views_count);

        $this->withCookie('visitor_id', '0e7bfa41-1c1f-4f7e-8b1a-1a2b3c4d5e6f')->get(route('properties.show', $property));
        $this->assertSame(2, $property->fresh()->views_count);

        $this->travel(1)->day();
        $this->withCookie('visitor_id', $visitor)->get(route('properties.show', $property));
        $this->assertSame(3, $property->fresh()->views_count);
    }

    public function test_bots_and_admin_are_not_counted(): void
    {
        $property = $this->property(['views_count' => 0]);

        $this->withHeader('User-Agent', 'facebookexternalhit/1.1')->get(route('properties.show', $property))->assertOk();

        $admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
        $this->actingAs($admin)->get(route('properties.show', $property));

        $this->assertSame(0, $property->fresh()->views_count);
    }

    public function test_visitor_cookie_is_set(): void
    {
        $this->get(route('home'))->assertCookie('visitor_id');
    }

    /* ----------------------------- Discuter ----------------------------- */

    public function test_guest_clicking_discuss_opens_the_auth_modal(): void
    {
        $property = $this->property();

        Livewire::test(PropertyShow::class, ['property' => $property])
            ->call('startConversation')
            ->assertDispatched('open-auth-modal', action: 'chat', property_id: $property->id);

        // Bouton "Discuter" d'un invité : ouvre le modal, avec un lien de secours vers /login?action=chat
        $this->get(route('properties.show', $property))
            ->assertSee("open-auth-modal', { action: 'chat', property_id: {$property->id} }", false)
            ->assertSee(e(route('login', ['action' => 'chat', 'property' => $property->id])), false);

        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_client_opens_a_single_conversation_per_property(): void
    {
        $client = User::factory()->create()->assignRole(User::ROLE_CLIENT);
        $property = $this->property();

        $component = Livewire::actingAs($client)->test(PropertyShow::class, ['property' => $property]);
        $component->call('startConversation');
        $component->call('startConversation'); // double clic

        $this->assertSame(1, Conversation::where('property_id', $property->id)->where('user_id', $client->id)->count());
    }

    public function test_admin_cannot_open_a_conversation(): void
    {
        $admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);

        Livewire::actingAs($admin)->test(PropertyShow::class, ['property' => $this->property()])
            ->call('startConversation')
            ->assertForbidden();
    }

    public function test_quick_registration_from_discuss_opens_the_conversation(): void
    {
        $property = $this->property();

        $component = Livewire::test(AuthModal::class)
            ->assertDontSee('Créer mon compte')                       // rien n'est chargé avant l'ouverture
            ->call('open', ['action' => 'chat', 'property_id' => $property->id, 'tab' => 'register'])
            ->assertSet('ready', true)
            ->assertSee('Créer mon compte et discuter');
        $this->travel(3)->seconds(); // délai minimal anti-robot

        $component
            ->set('register.name', 'Aya Kouamé')
            ->set('register.phone', '+225 05 44 33 22 11')
            ->set('register.email', 'aya@example.com')
            ->set('register.password', 'Motdepasse1')
            ->set('register.password_confirmation', 'Motdepasse1')
            ->set('register.terms', true)
            ->call('signUp')
            ->assertHasNoErrors();

        $user = User::where('email', 'aya@example.com')->first();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('+2250544332211', $user->phone);
        $this->assertTrue($user->hasRole(User::ROLE_CLIENT));

        $conversation = Conversation::where('user_id', $user->id)->where('property_id', $property->id)->sole();
        $component->assertRedirect(route('conversations.show', $conversation));
    }

    public function test_quick_login_adds_the_favorite_without_reloading(): void
    {
        $user = User::factory()->create(['phone' => '+2250708123456'])->assignRole(User::ROLE_CLIENT);
        $property = $this->property();

        Livewire::test(AuthModal::class)
            ->call('open', ['action' => 'favorite', 'property_id' => $property->id])
            ->set('login.identifier', '07 08 12 34 56')
            ->set('login.password', 'mauvais')
            ->call('signIn')
            ->assertHasErrors('login.general')
            ->set('login.password', 'password')
            ->call('signIn')
            ->assertHasNoErrors()
            ->assertNoRedirect()
            ->assertDispatched('favorite-toggled', id: $property->id, added: true)
            ->assertDispatched('close-modal', name: 'auth')
            ->assertDispatched('auth-success');

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->favorites()->whereKey($property->id)->exists());
    }

    public function test_guest_favorite_click_opens_the_auth_modal(): void
    {
        $property = $this->property();

        Livewire::test(PropertyShow::class, ['property' => $property])
            ->call('toggleFavorite', $property->id)
            ->assertReturned(null)
            ->assertDispatched('open-auth-modal', action: 'favorite', property_id: $property->id);
    }

    public function test_auth_modal_ignores_unknown_actions(): void
    {
        Livewire::test(AuthModal::class)
            ->call('open', ['action' => 'delete-everything', 'property_id' => 'abc'])
            ->assertSet('action', null)
            ->assertSet('propertyId', null);
    }
}
