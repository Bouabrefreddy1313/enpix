<?php

namespace Tests\Feature;

use App\Livewire\Admin\Properties\Editor as AdminEditor;
use App\Livewire\Admin\Settings as AdminSettings;
use App\Livewire\Pages\PropertyShow;
use App\Livewire\Seller\Properties\Editor as SellerEditor;
use App\Models\Property;
use App\Models\User;
use App\Services\CoutEntree;
use App\Services\PropertyModerationService;
use App\Services\SellerPropertyService;
use App\Support\Offre;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Promesse EnPix : frais d'agence réduits (30 %) et visites à petit prix, sur les logements gérés par l'agence.
 * Calcul, paramètres, options réservées à l'admin, affichage conditionnel (cartes, fiche, recherche).
 */
class OfferTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['media-library.queue_conversions_by_default' => false]);
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->seller = User::factory()->seller()->create();
    }

    private function enpixListing(array $attributes = []): Property
    {
        $property = Property::factory()->create([
            'title' => 'Appartement EnPix Angré', 'type' => 'appartement', 'rooms' => 3, 'commune' => 'Cocody', 'quartier' => 'Angré',
            'price' => 100000, 'deposit_months' => 2, 'advance_months' => 2, 'agency_fee_type' => 'mois', 'agency_fee' => 1,
            'user_id' => $this->admin->id, ...$attributes,
        ]);
        $property->forceFill(['offre_frais_reduits' => true, 'offre_visite_reduite' => true])->save();

        return $property->fresh();
    }

    private function sellerListing(array $attributes = []): Property
    {
        return Property::factory()->create([
            'title' => 'Appartement vendeur Marcory', 'type' => 'appartement', 'rooms' => 3, 'commune' => 'Marcory',
            'price' => 100000, 'deposit_months' => 2, 'advance_months' => 2, 'agency_fee_type' => 'mois', 'agency_fee' => 1,
            'user_id' => $this->seller->id, ...$attributes,
        ]);
    }

    /* ============================ Calcul ============================ */

    public function test_entry_cost_with_and_without_the_offer(): void
    {
        $enpix = CoutEntree::pour($this->enpixListing());
        $this->assertSame(30000, $enpix['agency_fee']);         // 100 000 × 30 %
        $this->assertSame(430000, $enpix['total']);             // 100 000 × (2 + 2) + 30 000
        $this->assertSame(70000, $enpix['savings']);            // 100 000 × 1 mois − 30 000
        $this->assertSame(500000, $enpix['market_total']);
        $this->assertSame(100000, $enpix['lines'][2]['market']); // prix barré

        $seller = CoutEntree::pour($this->sellerListing());
        $this->assertSame(100000, $seller['agency_fee']);       // valeur saisie : 1 mois
        $this->assertSame(500000, $seller['total']);
        $this->assertNull($seller['savings']);
        $this->assertFalse($seller['reduced']);

        $stored = $this->enpixListing();
        $this->assertSame(430000, $stored->entry_cost);
        $this->assertSame(70000, $stored->offre_economie);

        // Format : espace insécable comme séparateur de milliers
        $this->assertSame("130\u{00A0}000\u{00A0}FCFA", Offre::fcfa(130000));
        $this->assertSame(4000, Offre::visites(3));
        $this->assertSame(15000, Offre::visitesMarche(3));
    }

    public function test_changing_the_percentage_updates_the_whole_site(): void
    {
        $property = $this->enpixListing();

        Livewire::actingAs($this->admin)->test(AdminSettings::class)
            ->set('values.offre__frais_agence_pourcentage', '25')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(25.0, Offre::pourcentage());
        $this->assertSame(75, Offre::reduction());
        $this->assertSame(425000, $property->fresh()->entry_cost);
        $this->assertSame(75000, $property->fresh()->offre_economie);

        $this->get('/')->assertSee('frais d\'agence à 25', false)->assertDontSee('à 30 %');
        $this->get($property->url())->assertSee('Frais d\'agence -75', false);
    }

    /* ======================= Réservé à l'admin ======================= */

    public function test_admin_can_enable_the_offer_in_the_editor(): void
    {
        $property = $this->sellerListing(['user_id' => $this->admin->id]);

        Livewire::actingAs($this->admin)->test(AdminEditor::class, ['property' => $property])
            ->assertSee('Avantages EnPix')
            ->set('offreFraisReduits', true)
            ->set('offreVisiteReduite', true)
            ->call('save', 'keep')
            ->assertHasNoErrors();

        $property->refresh();
        $this->assertTrue($property->offre_frais_reduits);
        $this->assertTrue($property->offre_visite_reduite);
        $this->assertSame(430000, $property->entry_cost);
    }

    public function test_seller_can_never_see_or_enable_the_offer(): void
    {
        // Le formulaire vendeur n'affiche pas la section
        Livewire::actingAs($this->seller)->test(SellerEditor::class)
            ->assertDontSee('Avantages EnPix');

        // Requête forcée sur les propriétés du composant : refusée
        Livewire::actingAs($this->seller)->test(SellerEditor::class)
            ->set('offreFraisReduits', true)
            ->assertForbidden();

        // Champs forcés dans les données du vendeur : ignorés par le service
        $result = app(SellerPropertyService::class)->save($this->seller, null, [
            'title' => 'Studio vendeur Koumassi', 'type' => 'studio', 'price' => 80000, 'commune' => 'Koumassi', 'quartier' => 'Remblais',
            'city' => 'Abidjan', 'description' => 'Studio propre et calme proche du marché, compteur individuel.',
            'offre_frais_reduits' => true, 'offre_visite_reduite' => true,
        ], ['imageOrder' => [], 'coverKey' => null, 'images' => [], 'videoOrder' => [], 'videos' => [], 'posters' => [], 'removed' => []]);

        $this->assertFalse($result['property']->fresh()->offre_frais_reduits);
        $this->assertFalse($result['property']->fresh()->offre_visite_reduite);

        // Jamais assignables en masse, et la policy les réserve à l'admin
        $this->assertFalse((new Property)->isFillable('offre_frais_reduits'));
        $this->assertFalse($this->seller->can('manageOffers', Property::class));
        $this->assertTrue($this->admin->can('manageOffers', Property::class));
    }

    public function test_offer_stays_disabled_when_admin_validates_a_seller_listing(): void
    {
        $property = $this->sellerListing(['status' => 'en_attente', 'published_at' => null]);
        $property->addMedia(UploadedFile::fake()->image('a.jpg', 800, 600))->toMediaCollection('cover');

        app(PropertyModerationService::class)->approve($property->fresh(), $this->admin, true);

        $property->refresh();
        $this->assertSame('publie', $property->status->value);
        $this->assertFalse($property->offre_frais_reduits);
        $this->assertFalse($property->offre_visite_reduite);
    }

    /* ============================ Affichage ============================ */

    public function test_cards_show_offer_elements_only_on_enpix_listings(): void
    {
        $this->enpixListing();
        $this->sellerListing();

        $html = $this->get('/location')->assertOk()->getContent();

        // Une seule carte porte les éléments EnPix
        $this->assertSame(1, substr_count($html, 'Géré par EnPix'));
        $this->assertStringContainsString('Frais d\'agence -70', $html);
        $this->assertStringContainsString('vous économisez 70', $html);

        // Filtre « Avantages EnPix uniquement »
        $this->get('/location?avantages=1')->assertOk()
            ->assertSee('Appartement EnPix Angré')
            ->assertDontSee('Appartement vendeur Marcory');
    }

    public function test_detail_page_compares_only_for_enpix_listings(): void
    {
        $enpix = $this->enpixListing();

        $this->get($enpix->url())->assertOk()
            ->assertSee('Combien faut-il pour entrer ?')
            ->assertSee('Vous économisez 70', false)
            ->assertSee('au lieu de 500', false)
            ->assertSee('Programmer une visite')
            ->assertSee('Comment ça marche ?')
            ->assertSee('"name":"Frais d\'agence (30 % d\'un mois de loyer)"', false);

        $seller = $this->sellerListing();

        $this->get($seller->url())->assertOk()
            ->assertSee('Combien faut-il pour entrer ?')
            ->assertDontSee('Vous économisez')
            ->assertDontSee('Programmer une visite')
            ->assertDontSee('Géré par EnPix')
            ->assertDontSee('Frais d\'agence -', false);
    }

    public function test_visit_request_opens_chat_with_prefilled_message(): void
    {
        $property = $this->enpixListing();
        $client = User::factory()->client()->create();

        Livewire::actingAs($client)->test(PropertyShow::class, ['property' => $property])
            ->call('requestVisit')
            ->assertRedirectContains('?visite=1');

        $conversation = $client->conversations()->first() ?? \App\Models\Conversation::query()->where('user_id', $client->id)->firstOrFail();
        $this->assertNotNull($conversation->visit_requested_at);

        $this->actingAs($client)->get(route('conversations.show', $conversation).'?visite=1')->assertOk()
            ->assertSee('Je souhaite visiter ce logement', false)
            ->assertSee('Bienvenue chez EnPix');
    }

    public function test_promise_is_shown_across_the_site(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Louez sans vous ruiner')
            ->assertSee('Pourquoi EnPix ?')
            ->assertSee('Ailleurs ou chez EnPix ?')
            ->assertSee('Calculez votre économie')
            ->assertSee('Sur les logements gérés par EnPix', false)
            ->assertSee('Frais d\'agence réduits à 30 %', false); // barre d'annonce

        $this->get('/nos-avantages')->assertOk()
            ->assertSee('Frais d\'agence réduits à 30 % – Location à Abidjan | EnPix')
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('Pourquoi certaines annonces n\'ont pas l\'avantage ?', false)
            ->assertSee("15\u{00A0}000\u{00A0}F", false)   // 3 visites ailleurs
            ->assertSee("4\u{00A0}000\u{00A0}F", false);   // 3 visites chez EnPix

        // Compteur public désactivé par défaut
        $this->assertFalse((bool) Settings::get('offre.afficher_compteur'));
    }
}
