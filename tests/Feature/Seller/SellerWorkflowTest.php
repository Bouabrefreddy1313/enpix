<?php

namespace Tests\Feature\Seller;

use App\Enums\PropertyStatus;
use App\Livewire\Admin\Moderation\Index as ModerationIndex;
use App\Livewire\Admin\Moderation\Review;
use App\Livewire\Pages\Search;
use App\Livewire\Seller\BecomeSeller;
use App\Livewire\Seller\Properties\Editor as SellerEditor;
use App\Livewire\Seller\Properties\Index as SellerProperties;
use App\Models\Property;
use App\Models\User;
use App\Notifications\PropertyApproved;
use App\Notifications\PropertyChangesRequested;
use App\Notifications\PropertyChangesSubmitted;
use App\Notifications\PropertyRejected;
use App\Notifications\PropertySubmitted;
use App\Notifications\SellerRegistered;
use App\Services\PropertyModerationService;
use App\Support\ContactScrubber;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SellerWorkflowTest extends TestCase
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
        $this->seller = User::factory()->seller()->create(['name' => 'Koffi Vendeur']);
    }

    private function sellerProperty(array $attributes = []): Property
    {
        return Property::factory()->create(['user_id' => $this->seller->id] + $attributes);
    }

    /** Remplit le formulaire du vendeur jusqu'à la dernière étape. */
    private function fillEditor(array $overrides = [])
    {
        $fields = array_merge([
            'title' => 'Villa 4 pièces à Cocody',
            'description' => 'Belle villa avec jardin, proche des écoles et des commerces du quartier.',
        ], $overrides);

        return Livewire::actingAs($this->seller)->test(SellerEditor::class)
            ->set('form.title', $fields['title'])
            ->set('form.type', 'villa')
            ->set('form.transaction', 'location')
            ->set('form.price', '400 000')
            ->set('form.price_period', 'mois')
            ->call('next')->assertHasNoErrors()
            ->set('form.commune', 'Cocody')
            ->set('form.quartier', 'Angré')
            ->call('next')->assertHasNoErrors()
            ->set('form.bedrooms', 3)
            ->set('form.bathrooms', 2)
            ->call('next')->assertHasNoErrors()
            ->set('upload', UploadedFile::fake()->image('salon.jpg', 1200, 900))
            ->call('next')->assertHasNoErrors()
            ->set('form.description', $fields['description'])
            ->set('form.is_featured', true); // tentative : ignorée pour un vendeur
    }

    /* ============================ Inscription et rôles ============================ */

    public function test_seller_can_register_and_admins_are_notified(): void
    {
        Notification::fake();

        $component = Volt::test('auth.register')->call('choose', 'vendeur');
        $this->travel(3)->seconds();

        $component
            ->set('form.name', 'Awa Traoré')
            ->set('form.phone', '07 08 12 34 56')
            ->set('form.email', 'awa@example.com')
            ->set('form.password', 'Password1')
            ->set('form.password_confirmation', 'Password1')
            ->set('form.seller_type', 'agence')
            ->set('form.agency_name', 'Agence Les Palmiers')
            ->set('form.commune', 'Cocody')
            ->set('form.whatsapp', '05 44 33 22 11')
            ->set('form.terms', true)
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('seller.dashboard'));

        $user = User::where('email', 'awa@example.com')->first();
        $this->assertTrue($user->isSeller());
        $this->assertFalse($user->hasRole(User::ROLE_CLIENT)); // un seul rôle
        $this->assertSame('Agence Les Palmiers', $user->sellerProfile->agency_name);
        $this->assertSame('+2250544332211', $user->sellerProfile->whatsapp);
        $this->assertFalse($user->sellerProfile->is_verified);

        Notification::assertSentTo($this->admin, SellerRegistered::class);
    }

    public function test_agency_name_is_required_for_an_agency(): void
    {
        $component = Volt::test('auth.register')->call('choose', 'vendeur');
        $this->travel(3)->seconds();

        $component->set('form.name', 'Awa Traoré')->set('form.phone', '0708123456')->set('form.email', 'awa@example.com')
            ->set('form.password', 'Password1')->set('form.password_confirmation', 'Password1')
            ->set('form.seller_type', 'agence')->set('form.commune', 'Cocody')->set('form.whatsapp', '0544332211')->set('form.terms', true)
            ->call('register')
            ->assertHasErrors('form.agency_name');
    }

    public function test_login_redirects_according_to_the_role(): void
    {
        Volt::test('auth.login')->set('form.identifier', $this->seller->email)->set('form.password', 'password')
            ->call('login')->assertRedirect(route('seller.dashboard'));

        auth()->logout();

        Volt::test('auth.login')->set('form.identifier', $this->admin->email)->set('form.password', 'password')
            ->call('login')->assertRedirect(route('admin.dashboard'));

        auth()->logout();
        $client = User::factory()->client()->create();

        Volt::test('auth.login')->set('form.identifier', $client->email)->set('form.password', 'password')
            ->call('login')->assertRedirect(route('home'));
    }

    public function test_role_areas_are_protected(): void
    {
        $client = User::factory()->client()->create();

        $this->actingAs($client)->get(route('seller.dashboard'))->assertForbidden();
        $this->actingAs($this->seller)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($this->seller)->get(route('seller.dashboard'))->assertOk()->assertSee('Mes annonces');
        $this->actingAs($this->admin)->get(route('seller.dashboard'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('conversations.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.moderation.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.sellers.index'))->assertOk()->assertSee('Koffi Vendeur');
    }

    public function test_a_client_can_become_a_seller(): void
    {
        Notification::fake();
        $client = User::factory()->client()->create(['phone' => '+2250708123456']);

        $this->actingAs($client)->get(route('profile'))->assertSee('Je veux publier un bien');

        Livewire::actingAs($client)->test(BecomeSeller::class)
            ->set('seller_type', 'particulier')
            ->set('commune', 'Marcory')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('seller.dashboard'));

        $client->refresh();
        $this->assertTrue($client->isSeller());
        $this->assertFalse($client->hasRole(User::ROLE_CLIENT));
        $this->assertSame('+2250708123456', $client->sellerProfile->whatsapp);
        Notification::assertSentTo($this->admin, SellerRegistered::class);
    }

    /* ============================ Visibilité publique ============================ */

    public function test_only_published_listings_are_visible_publicly(): void
    {
        $published = $this->sellerProperty(['title' => 'Annonce validée', 'status' => PropertyStatus::Publie]);
        $this->sellerProperty(['title' => 'Annonce en attente', 'status' => PropertyStatus::EnAttente, 'published_at' => null]);
        $this->sellerProperty(['title' => 'Annonce refusée', 'status' => PropertyStatus::Refuse, 'published_at' => null]);

        Livewire::test(Search::class)
            ->assertSee('Annonce validée')
            ->assertDontSee('Annonce en attente')
            ->assertDontSee('Annonce refusée');

        // Suspension du vendeur : toutes ses annonces disparaissent
        $this->seller->sellerProfile->forceFill(['suspended_at' => now()])->save();

        $this->assertFalse(Property::query()->published()->whereKey($published->id)->exists());
        $this->get(route('properties.show', $published))->assertNotFound();
    }

    public function test_property_page_never_shows_the_seller_and_shows_the_owner_banner(): void
    {
        config(['immo.phone' => '+225 27 22 00 00 00']);
        $property = $this->sellerProperty(['status' => PropertyStatus::Publie]);

        $this->get(route('properties.show', $property))
            ->assertOk()
            ->assertDontSee('Koffi Vendeur')
            ->assertDontSee($this->seller->email)
            ->assertSee('tel:+2252722000000', false);

        $this->actingAs($this->seller)->get(route('properties.show', $property))
            ->assertOk()
            ->assertSee('C\'est votre annonce', false)
            ->assertSee(route('seller.properties.show', $property));

        // Aperçu de sa propre annonce en attente (invisible pour les autres)
        $pending = $this->sellerProperty(['status' => PropertyStatus::EnAttente, 'published_at' => null]);
        $this->actingAs($this->seller)->get(route('properties.show', $pending))->assertOk();
        $this->actingAs(User::factory()->client()->create())->get(route('properties.show', $pending))->assertNotFound();
    }

    /* ============================ Cycle de validation ============================ */

    public function test_full_validation_cycle(): void
    {
        Notification::fake();

        // 1. Le vendeur dépose et soumet
        $this->fillEditor()->call('save', 'submit')->assertHasNoErrors()->assertRedirect(route('seller.properties.index'));

        $property = Property::query()->sole();
        $this->assertSame(PropertyStatus::EnAttente, $property->status);
        $this->assertSame($this->seller->id, $property->user_id);
        $this->assertFalse($property->is_featured);              // mise en avant ignorée
        $this->assertNull($property->published_at);
        $this->assertNotNull($property->submitted_at);
        Notification::assertSentTo($this->admin, PropertySubmitted::class);

        // 2. File de validation de l'admin
        $this->actingAs($this->admin)->get(route('admin.moderation.index'))->assertSee($property->title);

        // 3. Corrections demandées : commentaire obligatoire
        Livewire::actingAs($this->admin)->test(Review::class, ['property' => $property])
            ->call('open', 'changes')->call('confirm')->assertHasErrors('comment')
            ->set('reasons', ['Informations manquantes'])->set('comment', 'Ajoutez la surface.')
            ->call('confirm')->assertHasNoErrors();

        $property->refresh();
        $this->assertSame(PropertyStatus::ACorriger, $property->status);
        $this->assertSame('Informations manquantes. Ajoutez la surface.', $property->admin_comment);
        Notification::assertSentTo($this->seller, PropertyChangesRequested::class);

        // 4. Le vendeur corrige et soumet à nouveau
        Livewire::actingAs($this->seller)->test(SellerProperties::class)->call('submit', $property->id);
        $this->assertSame(PropertyStatus::EnAttente, $property->refresh()->status);

        // 5. Refus sans motif : impossible
        Livewire::actingAs($this->admin)->test(Review::class, ['property' => $property])
            ->call('open', 'reject')->call('confirm')->assertHasErrors('comment');

        // 6. Approbation : "Photos vérifiées" obligatoire
        Livewire::actingAs($this->admin)->test(Review::class, ['property' => $property])
            ->call('open', 'approve')->call('confirm')->assertHasErrors('comment')
            ->set('photosVerified', true)->call('confirm')->assertHasNoErrors();

        $property->refresh();
        $this->assertSame(PropertyStatus::Publie, $property->status);
        $this->assertNotNull($property->published_at);
        $this->assertSame($this->admin->id, $property->validated_by);
        $this->assertTrue($property->isPubliclyVisible());
        Notification::assertSentTo($this->seller, PropertyApproved::class);

        // Journal complet : créée, soumise, à corriger, resoumise, publiée
        $this->assertSame(
            ['brouillon', 'en_attente', 'a_corriger', 'en_attente', 'publie'],
            $property->statusLogs()->reorder('id')->pluck('to_status')->map->value->all(),
        );
    }

    public function test_rejection_requires_a_reason_and_notifies_the_seller(): void
    {
        Notification::fake();
        $property = $this->sellerProperty(['status' => PropertyStatus::EnAttente, 'published_at' => null]);

        Livewire::actingAs($this->admin)->test(Review::class, ['property' => $property])
            ->call('open', 'reject')
            ->set('reasons', ['Prix incohérent'])
            ->call('confirm')
            ->assertHasNoErrors();

        $this->assertSame(PropertyStatus::Refuse, $property->refresh()->status);
        $this->assertSame('Prix incohérent', $property->rejection_reason);
        Notification::assertSentTo($this->seller, PropertyRejected::class);

        // Le vendeur voit le motif
        $this->actingAs($this->seller)->get(route('seller.properties.index', ['onglet' => 'refusees']))->assertSee('Prix incohérent');
    }

    public function test_changes_to_a_published_listing_wait_for_approval(): void
    {
        Notification::fake();
        $property = $this->sellerProperty(['title' => 'Titre en ligne', 'status' => PropertyStatus::Publie, 'price' => 300000]);

        Livewire::actingAs($this->seller)->test(SellerEditor::class, ['property' => $property])
            ->set('form.title', 'Nouveau titre proposé')
            ->set('form.price', '350 000')
            ->set('upload', UploadedFile::fake()->image('cuisine.jpg', 1200, 900))
            ->call('save', 'keep')
            ->assertHasNoErrors();

        $property->refresh();
        // La version en ligne ne change pas
        $this->assertSame('Titre en ligne', $property->title);
        $this->assertSame(PropertyStatus::Publie, $property->status);
        $this->assertSame('Nouveau titre proposé', $property->pending_changes['fields']['title']);
        $this->assertSame(350000, $property->pending_changes['fields']['price']);
        // La nouvelle photo reste invisible au public
        $this->assertCount(1, $property->getMedia('pending_images'));
        $this->assertFalse($property->getFirstMedia('pending_images')->getCustomProperty('approved'));
        $this->get(route('properties.show', $property))->assertSee('Titre en ligne')->assertDontSee('Nouveau titre proposé');
        Notification::assertSentTo($this->admin, PropertyChangesSubmitted::class);

        // L'admin compare puis publie les modifications
        Livewire::actingAs($this->admin)->test(Review::class, ['property' => $property])
            ->assertSee('Nouveau titre proposé')
            ->assertSee('Titre en ligne')
            ->call('open', 'approve')->set('photosVerified', true)->call('confirm')
            ->assertHasNoErrors();

        $property->refresh();
        $this->assertSame('Nouveau titre proposé', $property->title);
        $this->assertSame(350000, $property->price);
        $this->assertNull($property->pending_changes);
        $this->assertCount(0, $property->getMedia('pending_images'));
        // La photo approuvée est publique (devenue couverture : l'annonce de test n'en avait pas)
        $this->assertTrue($property->media()->whereIn('collection_name', ['cover', 'images'])->get()->contains(fn ($m) => $m->getCustomProperty('approved') === true));
    }

    public function test_rejected_changes_keep_the_online_version(): void
    {
        $property = $this->sellerProperty(['title' => 'Titre en ligne', 'status' => PropertyStatus::Publie]);
        $property->forceFill(['pending_changes' => ['fields' => ['title' => 'Mauvais titre'], 'added_media' => [], 'removed_media' => []]])->save();

        Livewire::actingAs($this->admin)->test(Review::class, ['property' => $property])
            ->call('open', 'reject')->set('comment', 'Titre trompeur')->call('confirm')->assertHasNoErrors();

        $property->refresh();
        $this->assertSame('Titre en ligne', $property->title);
        $this->assertSame(PropertyStatus::Publie, $property->status);
        $this->assertNull($property->pending_changes);
    }

    public function test_admin_can_approve_several_listings_at_once(): void
    {
        $a = $this->sellerProperty(['status' => PropertyStatus::EnAttente, 'published_at' => null]);
        $b = $this->sellerProperty(['status' => PropertyStatus::EnAttente, 'published_at' => null]);

        Livewire::actingAs($this->admin)->test(ModerationIndex::class)
            ->set('selected', [$a->id, $b->id])
            ->call('approveSelected')->assertHasErrors('photosVerified')
            ->set('photosVerified', true)
            ->call('approveSelected')->assertHasNoErrors();

        $this->assertSame(PropertyStatus::Publie, $a->refresh()->status);
        $this->assertSame(PropertyStatus::Publie, $b->refresh()->status);
    }

    public function test_admin_created_listing_is_published_directly(): void
    {
        Livewire::actingAs($this->admin)->test(\App\Livewire\Admin\Properties\Editor::class)
            ->set('form.title', 'Studio meublé à Marcory')->set('form.type', 'studio')->set('form.transaction', 'location')
            ->set('form.price', '150000')->set('form.price_period', 'mois')
            ->set('form.commune', 'Marcory')->set('form.quartier', 'Zone 4')
            ->set('upload', UploadedFile::fake()->image('studio.jpg', 1200, 900))
            ->set('form.description', 'Studio meublé, climatisé, proche de toutes commodités et des transports.')
            ->call('save', 'publish')->assertHasNoErrors();

        $property = Property::query()->sole();
        $this->assertSame(PropertyStatus::Publie, $property->status);
        $this->assertSame($this->admin->id, $property->user_id);
    }

    /* ============================ Notifications et profil ============================ */

    public function test_notification_bell_lists_and_marks_notifications_as_read(): void
    {
        $property = $this->sellerProperty(['status' => PropertyStatus::EnAttente, 'published_at' => null]);
        app(PropertyModerationService::class)->approve($property, $this->admin, photosVerified: true);

        $this->assertSame(1, $this->seller->unreadNotifications()->count());

        Livewire::actingAs($this->seller)->test(\App\Livewire\NotificationBell::class)
            ->assertSee('1 non lue')
            ->call('toggle')
            ->assertSee('Votre annonce est en ligne')
            ->call('markAllAsRead')
            ->assertDontSee('1 non lue');

        $this->assertSame(0, $this->seller->unreadNotifications()->count());

        // Ouvrir une notification : marquée comme lue puis redirection vers son lien
        $notification = $this->seller->notifications()->first();
        $notification->markAsUnread();
        $this->actingAs($this->seller)->get(route('notifications.open', $notification->id))
            ->assertRedirect(route('properties.show', $property));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_seller_profile_shows_the_verified_badge(): void
    {
        $this->actingAs($this->seller)->get(route('profile'))->assertOk()->assertSee('Profil vendeur')->assertSee('Vérification en attente');

        $this->seller->sellerProfile->forceFill(['is_verified' => true])->save();
        $this->actingAs($this->seller)->get(route('profile'))->assertSee('Vendeur vérifié');
        $this->actingAs($this->seller)->get(route('seller.dashboard'))->assertSee('Vendeur vérifié');
    }

    /* ============================ Protections ============================ */

    public function test_contact_details_are_masked_and_flagged(): void
    {
        $this->fillEditor([
            'title' => 'Villa à louer appelez le 07 08 12 34 56',
            'description' => 'Belle villa. Contact : koffi@gmail.com ou WhatsApp https://wa.me/2250708123456 pour visiter.',
        ])->call('save', 'draft')->assertHasNoErrors();

        $property = Property::query()->sole();
        $this->assertStringNotContainsString('07 08 12 34 56', $property->title);
        $this->assertStringContainsString(ContactScrubber::MASK, $property->title);
        $this->assertStringNotContainsString('koffi@gmail.com', $property->description);
        $this->assertStringNotContainsString('wa.me', $property->description);
        $this->assertContains('koffi@gmail.com', $property->flags['contacts']);

        // Signalé à l'admin lors de la validation
        $alerts = app(PropertyModerationService::class)->alerts($property);
        $this->assertTrue(collect($alerts)->contains(fn ($a) => $a['title'] === 'Coordonnées détectées et masquées'));
    }

    public function test_contact_scrubber_ignores_prices_and_surfaces(): void
    {
        $text = 'Loyer 250 000 FCFA, caution 2 mois, 450 m², construit en 2019.';
        $this->assertFalse(ContactScrubber::contains($text));

        foreach (['07.08.12.34.56', '+225 0708123456', '00225 05 44 33 22 11', 'jean [at] yahoo [dot] fr', 'www.mon-agence.ci'] as $contact) {
            $this->assertTrue(ContactScrubber::contains('Contact : '.$contact), $contact);
        }
    }

    public function test_seller_cannot_manage_someone_else_listing_nor_its_status(): void
    {
        $other = User::factory()->seller()->create();
        $foreign = Property::factory()->create(['user_id' => $other->id, 'status' => PropertyStatus::Brouillon]);

        $this->actingAs($this->seller)->get(route('seller.properties.edit', $foreign))->assertForbidden();
        $this->actingAs($this->seller)->get(route('seller.properties.show', $foreign))->assertForbidden();

        $own = $this->sellerProperty(['status' => PropertyStatus::EnAttente, 'published_at' => null]);
        // En cours d'examen : verrouillée
        $this->actingAs($this->seller)->get(route('seller.properties.edit', $own))->assertForbidden();
        $this->assertFalse($this->seller->can('approve', $own));
        $this->assertFalse($this->seller->can('manage', $own));
    }

    public function test_seller_can_mark_a_listing_as_rented_without_validation(): void
    {
        $property = $this->sellerProperty(['status' => PropertyStatus::Publie, 'transaction' => 'location']);

        Livewire::actingAs($this->seller)->test(SellerProperties::class)
            ->call('close', $property->id, 'loue')
            ->assertHasNoErrors();

        $this->assertSame(PropertyStatus::Loue, $property->refresh()->status);

        // Mais jamais "publie" lui-même
        Livewire::actingAs($this->seller)->test(SellerProperties::class)
            ->call('close', $property->id, 'publie')
            ->assertStatus(403);
    }

    public function test_submissions_are_rate_limited_per_seller(): void
    {
        $moderation = app(PropertyModerationService::class);

        foreach (range(1, PropertyModerationService::MAX_SUBMISSIONS_PER_DAY) as $i) {
            \Illuminate\Support\Facades\RateLimiter::hit('property-submit:'.$this->seller->id, 86400);
        }

        $property = $this->sellerProperty(['status' => PropertyStatus::Brouillon, 'published_at' => null]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $moderation->submit($property, $this->seller);
    }
}
