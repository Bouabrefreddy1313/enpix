<?php

namespace Tests\Feature;

use App\Enums\PropertyStatus;
use App\Jobs\NotifyMatchingFavorites;
use App\Livewire\NotificationBell;
use App\Livewire\Pages\Profile;
use App\Livewire\Pages\PropertyShow;
use App\Models\Property;
use App\Models\User;
use App\Notifications\MatchingPropertyPublished;
use App\Notifications\PropertyApproved;
use App\Services\PropertyModerationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

/**
 * Alertes : annonceurs suivis, zones surveillées, préférences, push (même application fermée) et in-app.
 */
class NotificationAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->seller = User::factory()->seller()->create(['name' => 'Koffi Vendeur']);
        $this->client = User::factory()->client()->create();
    }

    private function subscribe(User $user): void
    {
        $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/'.$user->id, 'p256dh-key', 'auth-token', 'aes128gcm');
    }

    private function publishedSellerProperty(array $attributes = []): Property
    {
        return Property::factory()->create(['user_id' => $this->seller->id, 'status' => PropertyStatus::Publie] + $attributes);
    }

    /* ============================ Suivre un annonceur ============================ */

    public function test_client_follows_an_advertiser_without_seeing_his_identity(): void
    {
        $property = $this->publishedSellerProperty();

        $this->actingAs($this->client)->get(route('properties.show', $property))
            ->assertSee('Ses prochaines annonces vous intéressent ?')
            ->assertDontSee('Koffi Vendeur');

        Livewire::actingAs($this->client)->test(PropertyShow::class, ['property' => $property])
            ->call('toggleFollow')
            ->assertSet('isFollowing', true);

        $this->assertTrue($this->client->followedSellers()->whereKey($this->seller->id)->exists());

        // Profil : annonceur suivi, sans son nom
        $this->actingAs($this->client)->get(route('profile'))
            ->assertSee('Annonceurs suivis')
            ->assertSee($property->title)
            ->assertDontSee('Koffi Vendeur');

        // Ne plus suivre (par l'identifiant du suivi)
        $followId = \Illuminate\Support\Facades\DB::table('seller_follows')->value('id');
        Livewire::actingAs($this->client)->test(Profile::class)->call('unfollow', $followId);
        $this->assertFalse($this->client->followedSellers()->exists());
    }

    public function test_follow_is_not_offered_to_sellers_nor_for_agency_listings(): void
    {
        $property = $this->publishedSellerProperty();
        $agencyListing = Property::factory()->create(['user_id' => $this->admin->id, 'status' => PropertyStatus::Publie]);

        // Le vendeur sur sa propre annonce, un autre vendeur, une annonce de l'agence : pas de bouton
        $this->actingAs($this->seller)->get(route('properties.show', $property))->assertDontSee('Ses prochaines annonces');
        $this->actingAs(User::factory()->seller()->create())->get(route('properties.show', $property))->assertDontSee('Ses prochaines annonces');
        $this->actingAs($this->client)->get(route('properties.show', $agencyListing))->assertDontSee('Ses prochaines annonces');

        Livewire::actingAs(User::factory()->seller()->create())->test(PropertyShow::class, ['property' => $property])
            ->call('toggleFollow')->assertForbidden();

        // Invité : modal de connexion
        auth()->logout();
        Livewire::test(PropertyShow::class, ['property' => $property])
            ->call('toggleFollow')->assertDispatched('open-auth-modal');
    }

    /* ============================ Nouvelle annonce ============================ */

    public function test_followers_are_alerted_when_the_advertiser_publishes(): void
    {
        Notification::fake();
        $this->subscribe($this->client);
        $this->client->followedSellers()->attach($this->seller);

        // L'annonce du vendeur est validée par l'admin → publication → alerte
        $property = Property::factory()->create(['user_id' => $this->seller->id, 'status' => PropertyStatus::EnAttente, 'published_at' => null]);
        app(PropertyModerationService::class)->approve($property, $this->admin, photosVerified: true);

        Notification::assertSentTo($this->client, MatchingPropertyPublished::class, function (MatchingPropertyPublished $n, array $channels) {
            $push = $n->toWebPush($this->client, $n)->toArray();

            return $n->reason === 'followed'
                && in_array(WebPushChannel::class, $channels, true)
                && in_array('database', $channels, true)
                && $push['title'] === 'Nouvelle annonce d\'un annonceur que vous suivez'
                && ! str_contains(json_encode($push), 'Koffi');
        });
        Notification::assertNotSentTo($this->seller, MatchingPropertyPublished::class);
    }

    public function test_clients_watching_a_zone_are_alerted(): void
    {
        Notification::fake();

        $this->client->forceFill(['notification_preferences' => ['communes' => ['Cocody'], 'transaction' => 'location']])->save();
        $wantsSale = User::factory()->client()->create(['notification_preferences' => ['communes' => ['Cocody'], 'transaction' => 'vente']]);
        $otherZone = User::factory()->client()->create(['notification_preferences' => ['communes' => ['Yopougon']]]);
        $zonesOff = User::factory()->client()->create(['notification_preferences' => ['communes' => ['Cocody'], 'zones' => false]]);

        $property = Property::factory()->create(['commune' => 'Cocody', 'transaction' => 'location', 'status' => PropertyStatus::Publie]);
        (new NotifyMatchingFavorites($property->id))->handle();

        Notification::assertSentTo($this->client, MatchingPropertyPublished::class, fn ($n) => $n->reason === 'zone' && $n->title($this->client) === 'Nouveau bien à Cocody');
        Notification::assertNotSentTo($wantsSale, MatchingPropertyPublished::class);
        Notification::assertNotSentTo($otherZone, MatchingPropertyPublished::class);
        Notification::assertNotSentTo($zonesOff, MatchingPropertyPublished::class);
        Notification::assertNotSentTo($this->admin, MatchingPropertyPublished::class);
    }

    public function test_a_client_gets_a_single_alert_per_listing(): void
    {
        Notification::fake();
        $this->client->followedSellers()->attach($this->seller);
        $this->client->forceFill(['notification_preferences' => ['communes' => ['Cocody']]])->save();

        // La publication déclenche les alertes (abonné ET zone surveillée) : une seule notification
        $this->publishedSellerProperty(['commune' => 'Cocody']);

        Notification::assertSentToTimes($this->client, MatchingPropertyPublished::class, 1);
    }

    public function test_preferences_are_saved_from_the_profile(): void
    {
        Livewire::actingAs($this->client)->test(Profile::class)
            ->set('alertCommunes', ['Cocody', 'Marcory'])
            ->set('alertTransaction', 'vente')
            ->set('notifyMessages', false)
            ->assertHasNoErrors();

        $prefs = $this->client->fresh()->notificationPreferences();
        $this->assertSame(['Cocody', 'Marcory'], $prefs['communes']);
        $this->assertSame('vente', $prefs['transaction']);
        $this->assertFalse($prefs['messages']);
        $this->assertFalse($this->client->fresh()->wantsNotification('messages'));

        // Commune inconnue refusée
        Livewire::actingAs($this->client)->test(Profile::class)
            ->set('alertCommunes', ['Paris'])
            ->assertHasErrors('alertCommunes.0');
    }

    /* ============================ Push et in-app ============================ */

    public function test_seller_notifications_are_also_pushed_when_subscribed(): void
    {
        Notification::fake();
        $this->subscribe($this->seller);

        $property = Property::factory()->create(['user_id' => $this->seller->id, 'status' => PropertyStatus::EnAttente, 'published_at' => null]);
        app(PropertyModerationService::class)->approve($property, $this->admin, photosVerified: true);

        Notification::assertSentTo($this->seller, PropertyApproved::class, function (PropertyApproved $n, array $channels) use ($property) {
            $push = $n->toWebPush($this->seller, $n)->toArray();

            return in_array(WebPushChannel::class, $channels, true)
                && $push['data']['url'] === route('properties.show', $property);
        });
    }

    public function test_message_push_respects_the_preference(): void
    {
        $this->subscribe($this->client);
        $this->client->forceFill(['notification_preferences' => ['messages' => false]])->save();

        $conversation = \App\Models\Conversation::factory()->create(['user_id' => $this->client->id]);
        $message = $conversation->messages()->create(['sender_id' => $this->admin->id, 'body' => 'Bonjour', 'type' => 'texte']);

        $channels = (new \App\Notifications\NewMessageReceived($message))->via($this->client->fresh());
        $this->assertNotContains(WebPushChannel::class, $channels);
        $this->assertContains('database', $channels); // la cloche reste alimentée
    }

    public function test_bell_shows_an_in_app_toast_when_a_notification_arrives(): void
    {
        $component = Livewire::actingAs($this->client)->test(NotificationBell::class)->assertSet('lastCount', 0);

        $property = $this->publishedSellerProperty();
        $this->client->notify(new MatchingPropertyPublished($property, 'zone'));

        $component->call('refresh')
            ->assertDispatched('toast')
            ->assertSet('lastCount', 1);
    }
}
