<?php

namespace Tests\Feature;

use App\Events\ConversationStarted;
use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Livewire\Conversations\Index;
use App\Livewire\Conversations\Show;
use App\Livewire\UnreadCounter;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;
use App\Services\ConversationService;
use App\Services\MessageService;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class RealtimeMessagingTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $admin;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->client = User::factory()->create(['name' => 'Aya Kouamé'])->assignRole(User::ROLE_CLIENT);
        $this->admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
        $this->conversation = Conversation::factory()->create([
            'property_id' => Property::factory()->create(['title' => 'Villa Riviera'])->id,
            'user_id' => $this->client->id,
        ]);
    }

    /** Autorisation de canal via le vrai broadcaster Reverb (signature calculée localement, sans réseau). */
    private function authChannel(User $user, string $channel)
    {
        config(['broadcasting.default' => 'reverb']);
        require base_path('routes/channels.php'); // enregistre les canaux sur le broadcaster Reverb

        return $this->actingAs($user)->post('/broadcasting/auth', [
            'channel_name' => $channel,
            'socket_id' => '1234.5678',
        ]);
    }

    /* ---------------------------- Canaux ---------------------------- */

    public function test_conversation_channel_is_restricted_to_owner_and_admins(): void
    {
        $id = $this->conversation->id;
        $stranger = User::factory()->create()->assignRole(User::ROLE_CLIENT);

        $this->authChannel($this->client, "private-conversation.$id")->assertOk();
        $this->authChannel($this->admin, "private-conversation.$id")->assertOk();
        $this->authChannel($stranger, "private-conversation.$id")->assertForbidden();
    }

    public function test_presence_channel_exposes_member_role_for_typing_indicator(): void
    {
        $response = $this->authChannel($this->client, 'presence-conversation.'.$this->conversation->id)->assertOk();

        $member = json_decode($response->json('channel_data'), true);
        $this->assertEquals($this->client->id, $member['user_id']); // chaîne côté protocole Pusher
        $this->assertSame(['id' => $this->client->id, 'name' => 'Aya', 'role' => 'client'], $member['user_info']);
    }

    public function test_admin_inbox_and_user_channels_are_protected(): void
    {
        $this->authChannel($this->admin, 'private-admin.inbox')->assertOk();
        $this->authChannel($this->client, 'private-admin.inbox')->assertForbidden();

        $this->authChannel($this->client, 'private-user.'.$this->client->id)->assertOk();
        $this->authChannel($this->client, 'private-user.'.$this->admin->id)->assertForbidden();
    }

    /* ---------------------------- Événements ---------------------------- */

    public function test_client_message_is_broadcast_now_to_conversation_and_admin_inbox(): void
    {
        Event::fake([MessageSent::class]);

        app(MessageService::class)->send($this->conversation, $this->client, 'Est-ce toujours disponible ?');

        Event::assertDispatched(MessageSent::class, function (MessageSent $event) {
            $channels = collect($event->broadcastOn())->map->name->all();
            $payload = $event->broadcastWith();

            return $event instanceof ShouldBroadcastNow
                && $channels === ['private-conversation.'.$this->conversation->id, 'private-admin.inbox']
                && $event->broadcastAs() === 'message.sent'
                && $payload['from_client'] === true
                && $payload['sender_name'] === 'Aya'
                && $payload['property_title'] === 'Villa Riviera'
                && $payload['preview'] === 'Est-ce toujours disponible ?';
        });
    }

    public function test_agency_reply_is_broadcast_to_the_client_user_channel(): void
    {
        Event::fake([MessageSent::class]);

        app(MessageService::class)->send($this->conversation, $this->admin, 'Oui, visite samedi ?');

        Event::assertDispatched(MessageSent::class, fn (MessageSent $e) => collect($e->broadcastOn())->map->name->all()
            === ['private-conversation.'.$this->conversation->id, 'private-user.'.$this->client->id]);
    }

    public function test_read_receipt_and_new_conversation_events(): void
    {
        Event::fake([MessageRead::class, ConversationStarted::class]);

        app(MessageService::class)->send($this->conversation, $this->admin, 'Bonjour');
        app(MessageService::class)->markAsRead($this->conversation, $this->client);

        Event::assertDispatched(MessageRead::class, fn (MessageRead $e) => $e->broadcastAs() === 'message.read'
            && $e->broadcastOn()[0]->name === 'private-conversation.'.$this->conversation->id
            && $e->readerId === $this->client->id);

        app(ConversationService::class)->open($this->client, Property::factory()->create());
        Event::assertDispatched(ConversationStarted::class, fn ($e) => $e->broadcastOn()[0]->name === 'private-admin.inbox');
    }

    public function test_a_reverb_outage_never_prevents_sending(): void
    {
        // Serveur Reverb injoignable : la diffusion échoue mais le message est bien enregistré
        config([
            'chat.driver' => 'reverb',
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
            'broadcasting.connections.reverb.options.scheme' => 'http',
        ]);

        $message = app(MessageService::class)->send($this->conversation, $this->client, 'Message malgré la panne');

        $this->assertDatabaseHas('messages', ['id' => $message->id, 'body' => 'Message malgré la panne']);
        $this->assertSame(1, $this->conversation->fresh()->admin_unread_count);
    }

    /* ----------------------------- Modes ----------------------------- */

    public function test_polling_mode_disables_broadcasting_and_polls_every_5s_and_20s(): void
    {
        config(['chat.driver' => 'polling']);

        $this->assertFalse((new MessageSent($this->conversation->messages()->create(['sender_id' => $this->client->id, 'body' => 'x'])))->broadcastWhen());

        $this->actingAs($this->client)->get(route('conversations.show', $this->conversation))
            ->assertSee('wire:poll.visible.5s="poll"', false)
            ->assertSee('<meta name="chat-driver" content="polling">', false);

        $this->actingAs($this->client)->get(route('conversations.index'))
            ->assertSee('wire:poll.visible.20s="refreshList"', false)
            ->assertDontSee('refreshCount', false); // plus de polling global des badges
    }

    public function test_reverb_mode_uses_websockets_with_a_slow_safety_poll(): void
    {
        config(['chat.driver' => 'reverb']);

        $this->actingAs($this->client)->get(route('conversations.show', $this->conversation))
            ->assertDontSee('wire:poll.5s', false)
            ->assertSee('wire:poll.visible.60s="poll"', false)
            ->assertSee('<meta name="chat-driver" content="reverb">', false)
            ->assertSee('data-chat-conversation="'.$this->conversation->id.'"', false);

        $this->actingAs($this->client)->get(route('conversations.index'))
            ->assertDontSee('wire:poll.20s', false);
    }

    /* --------------------------- Badge non lus --------------------------- */

    public function test_unread_counter_updates_badges_and_signals_new_messages_in_polling_mode(): void
    {
        config(['chat.driver' => 'polling']);

        $counter = Livewire::actingAs($this->client)->test(UnreadCounter::class)->assertSet('count', 0);

        app(MessageService::class)->send($this->conversation, $this->admin, 'Nouveau !');

        $counter->call('refreshCount')
            ->assertSet('count', 1)
            ->assertDispatched('unread-count', count: 1)
            ->assertDispatched('unread-increased');
    }

    public function test_unread_counter_listens_to_the_right_channel(): void
    {
        config(['chat.driver' => 'reverb']);

        $clientListeners = Livewire::actingAs($this->client)->test(UnreadCounter::class)->instance()->getListeners();
        $this->assertArrayHasKey('echo-private:user.'.$this->client->id.',.message.sent', $clientListeners);
        $this->assertArrayNotHasKey('echo-private:admin.inbox,.message.sent', $clientListeners);

        $adminListeners = Livewire::actingAs($this->admin)->test(UnreadCounter::class)->instance()->getListeners();
        $this->assertArrayHasKey('echo-private:admin.inbox,.message.sent', $adminListeners);
    }

    public function test_opening_a_chat_refreshes_the_badge(): void
    {
        app(MessageService::class)->send($this->conversation, $this->admin, 'Réponse');

        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $this->conversation])
            ->call('onMessageSent', ['sender_id' => $this->admin->id])
            ->assertDispatched('chat-received');

        Livewire::actingAs($this->client)->test(Index::class)->assertOk();
        $this->assertSame(0, $this->conversation->fresh()->client_unread_count);
    }
}
