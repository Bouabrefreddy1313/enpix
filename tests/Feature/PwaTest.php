<?php

namespace Tests\Feature;

use App\Console\Commands\GeneratePwaAssets;
use App\Jobs\NotifyMatchingFavorites;
use App\Livewire\Pages\Favorites;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;
use App\Notifications\MatchingPropertyPublished;
use App\Notifications\NewMessageReceived;
use App\Services\MessageService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

class PwaTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->client = User::factory()->create()->assignRole(User::ROLE_CLIENT);
        $this->admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
        config(['webpush.vapid.public_key' => 'BPublicKeyForTests']);
    }

    private function subscribe(User $user): void
    {
        $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/'.$user->id, 'p256dh-key', 'auth-token', 'aes128gcm');
    }

    /* ------------------------------ Pages ------------------------------ */

    public function test_head_contains_manifest_apple_meta_and_splash_screens(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="manifest" href="/build/manifest.webmanifest">', $html);
        $this->assertStringContainsString('<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">', $html);
        $this->assertStringContainsString('<meta name="apple-mobile-web-app-capable" content="yes">', $html);
        $this->assertStringContainsString('<meta name="apple-mobile-web-app-status-bar-style" content="default">', $html);
        $this->assertSame(count(GeneratePwaAssets::SPLASH_SCREENS), substr_count($html, 'rel="apple-touch-startup-image"'));
        $this->assertStringContainsString('<meta name="vapid-public-key" content="BPublicKeyForTests">', $html);
        $this->assertStringContainsString('x-data="installPrompt"', $html);
        $this->assertStringContainsString('x-data="updatePrompt"', $html);
    }

    public function test_offline_page_is_lightweight_and_not_tracked(): void
    {
        $this->get(route('offline'))
            ->assertOk()
            ->assertSee('Vous êtes hors ligne')
            // Aucun composant Livewire (la page doit fonctionner sans réseau ni JS applicatif)
            ->assertDontSee('wire:id', false)
            ->assertDontSee('resources/js/app.js', false);

        $this->assertDatabaseCount('page_visits', 0);
    }

    public function test_install_banner_is_not_shown_in_admin(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('x-data="installPrompt"', false)
            ->assertSee('x-data="updatePrompt"', false);
    }

    public function test_favorites_page_lists_the_users_favorites(): void
    {
        $this->get(route('favorites.index'))->assertRedirect(route('login'));

        $liked = Property::factory()->create(['title' => 'Villa aimée']);
        Property::factory()->create(['title' => 'Autre bien']);
        $this->client->favorites()->attach($liked);

        Livewire::actingAs($this->client)->test(Favorites::class)
            ->assertSee('Villa aimée')
            ->assertDontSee('Autre bien')
            ->call('toggleFavorite', $liked->id)
            ->assertDispatched('favorite-toggled')
            ->call('refresh')
            ->assertSee('Aucun favori pour le moment');
    }

    /* -------------------------- Abonnements push -------------------------- */

    public function test_push_subscription_can_be_stored_and_deleted(): void
    {
        $payload = [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
            'keys' => ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg'],
            'contentEncoding' => 'aes128gcm',
        ];

        $this->postJson(route('push.subscribe'), $payload)->assertUnauthorized();

        $this->actingAs($this->client)->postJson(route('push.subscribe'), $payload)->assertCreated();
        $this->actingAs($this->client)->postJson(route('push.subscribe'), $payload)->assertCreated(); // idempotent
        $this->assertSame(1, $this->client->pushSubscriptions()->count());

        $this->actingAs($this->client)->deleteJson(route('push.unsubscribe'), ['endpoint' => $payload['endpoint']])->assertOk();
        $this->assertSame(0, $this->client->pushSubscriptions()->count());
    }

    public function test_push_subscription_is_validated(): void
    {
        $this->actingAs($this->client)->postJson(route('push.subscribe'), ['endpoint' => 'http://insecure.example/x', 'keys' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['endpoint', 'keys.p256dh', 'keys.auth']);
    }

    /* ------------------------- Notifications push ------------------------- */

    public function test_new_client_message_is_pushed_to_subscribed_admins(): void
    {
        Notification::fake();
        $this->subscribe($this->admin);
        $otherAdmin = User::factory()->create()->assignRole(User::ROLE_ADMIN); // pas abonné

        $conversation = Conversation::factory()->create(['user_id' => $this->client->id]);
        app(MessageService::class)->send($conversation, $this->client, 'Le bien est-il disponible ?');

        // Admin abonné : cloche + push (+ e-mail s'il n'est pas en ligne)
        Notification::assertSentTo($this->admin, NewMessageReceived::class, function (NewMessageReceived $n, array $channels) use ($conversation) {
            $push = $n->toWebPush($this->admin, $n)->toArray();

            return in_array(WebPushChannel::class, $channels, true)
                && in_array('database', $channels, true)
                && $push['body'] === 'Le bien est-il disponible ?'
                && $push['data']['url'] === route('admin.conversations.index', ['c' => $conversation->id, 'type' => 'client_admin'])
                && $push['tag'] === 'conversation-'.$conversation->id;
        });

        // Admin non abonné : cloche (et e-mail), mais pas de push
        Notification::assertSentTo($otherAdmin, NewMessageReceived::class, fn (NewMessageReceived $n, array $channels) => ! in_array(WebPushChannel::class, $channels, true) && in_array('database', $channels, true));
        Notification::assertNotSentTo($this->client, NewMessageReceived::class);
    }

    public function test_agency_reply_is_pushed_to_the_client(): void
    {
        Notification::fake();
        $this->subscribe($this->client);

        $conversation = Conversation::factory()->create(['user_id' => $this->client->id]);
        app(MessageService::class)->send($conversation, $this->admin, 'Oui, visite samedi ?');

        Notification::assertSentTo($this->client, NewMessageReceived::class, fn (NewMessageReceived $n) => $n->toWebPush($this->client, $n)->toArray()['data']['url'] === route('conversations.show', $conversation));
    }

    public function test_publishing_a_property_notifies_clients_with_matching_favorites(): void
    {
        Notification::fake();

        $favorite = Property::factory()->create(['commune' => 'Cocody', 'type' => 'villa', 'transaction' => 'location']);
        $interested = User::factory()->create()->assignRole(User::ROLE_CLIENT);
        $interested->favorites()->attach($favorite);
        $this->subscribe($interested);

        $notInterested = User::factory()->create()->assignRole(User::ROLE_CLIENT);
        $notInterested->favorites()->attach(Property::factory()->create(['commune' => 'Yopougon', 'type' => 'studio']));
        $this->subscribe($notInterested);

        $draft = Property::factory()->draft()->create(['commune' => 'Cocody', 'type' => 'villa', 'transaction' => 'location', 'price_period' => 'mois']);
        $draft->update(['status' => 'publie']); // première publication → job (exécuté en sync dans les tests)

        Notification::assertSentTo($interested, MatchingPropertyPublished::class, fn ($n) => $n->property->is($draft));
        Notification::assertNotSentTo($notInterested, MatchingPropertyPublished::class);
    }

    public function test_matching_favorites_job_is_only_dispatched_on_first_publication(): void
    {
        Bus::fake([NotifyMatchingFavorites::class]);

        $property = Property::factory()->draft()->create();
        Bus::assertNotDispatched(NotifyMatchingFavorites::class);

        $property->update(['status' => 'publie']);
        Bus::assertDispatchedTimes(NotifyMatchingFavorites::class, 1);

        $property->update(['price' => 999000]); // simple modification : pas de nouvelle notification
        Bus::assertDispatchedTimes(NotifyMatchingFavorites::class, 1);
    }

    public function test_matching_favorites_can_be_disabled(): void
    {
        config(['immo.push.new_listing_alerts' => false]);
        Bus::fake([NotifyMatchingFavorites::class]);

        Property::factory()->create();

        Bus::assertNotDispatched(NotifyMatchingFavorites::class);
    }
}
