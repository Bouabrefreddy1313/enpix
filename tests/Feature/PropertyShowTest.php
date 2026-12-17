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
            'commune' => 'Riviera',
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
            ->assertSee('<meta property="og:title" content="Villa 5 pièces à Riviera Golf', false)
            ->assertSee('-og.jpg', false)
            ->assertSee('<link rel="canonical" href="'.route('properties.show', $property).'">', false)
            ->assertSee('"@type":"RealEstateListing"', false)
            ->assertSee('"priceCurrency":"XOF"', false);

        // Mode immersif : en-tête et barre d'onglets masqués sur mobile (attribut lu par le CSS)
        $response->assertSee('data-immersive', false);
    }

    public function test_drafts_are_hidden_from_visitors_but_previewable_by_admin(): void
    {
        $draft = Property::factory()->draft()->create();

        $this->get(route('properties.show', $draft))->assertNotFound();

        $admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
        $this->actingAs($admin)->get(route('properties.show', $draft))->assertOk()->assertSee('aperçu visible uniquement');
    }

    public function test_only_published_properties_are_public(): void
    {
        // Seules les annonces publiées sont visibles (règle des vendeurs : validation par l'admin)
        foreach ([PropertyStatus::Vendu, PropertyStatus::Loue, PropertyStatus::EnAttente, PropertyStatus::Refuse, PropertyStatus::ACorriger, PropertyStatus::Brouillon] as $status) {
            $property = Property::factory()->create(['status' => $status]);
            $this->get(route('properties.show', $property))->assertNotFound();
        }

        $this->get(route('properties.show', $this->property()))->assertOk();
    }

    public function test_similar_properties_are_listed(): void
    {
        $property = $this->property();
        Property::factory()->create(['title' => 'Appartement voisin Riviera', 'commune' => 'Riviera']);
        Property::factory()->create(['title' => 'Bien sans rapport', 'commune' => 'Yopougon', 'type' => $property->type === \App\Enums\PropertyType::Studio ? 'bureau' : 'studio']);

        // Section chargée en différé à l'approche du bas de page
        $this->get(route('properties.show', $property))->assertSeeLivewire(\App\Livewire\Property\SimilarProperties::class);

        Livewire::test(\App\Livewire\Property\SimilarProperties::class, ['property' => $property])
            ->assertSee('Biens similaires')
            ->assertSee('Appartement voisin Riviera')
            ->assertDontSee('Bien sans rapport');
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
