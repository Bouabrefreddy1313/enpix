<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Events\MessageRead;
use App\Livewire\Conversations\Index;
use App\Livewire\Conversations\Show;
use App\Livewire\Pages\PropertyShow;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Property;
use App\Models\User;
use App\Services\MessageService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ClientMessagingTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $admin;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        config(['media-library.queue_conversions_by_default' => false]);

        $this->seed(RoleSeeder::class);
        $this->client = User::factory()->create(['name' => 'Aya Kouamé'])->assignRole(User::ROLE_CLIENT);
        $this->admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
        $this->property = Property::factory()->create(['title' => 'Appartement Riviera 3']);
    }

    private function conversation(?User $client = null): Conversation
    {
        return Conversation::factory()->create([
            'property_id' => $this->property->id,
            'user_id' => ($client ?? $this->client)->id,
            'last_message_at' => null,
        ]);
    }

    /* ------------------------------ Accès ------------------------------ */

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('conversations.index'))->assertRedirect(route('login'));
    }

    public function test_client_only_sees_his_own_conversations(): void
    {
        $mine = $this->conversation();
        $other = $this->conversation(User::factory()->create()->assignRole(User::ROLE_CLIENT));

        $this->actingAs($this->client)->get(route('conversations.show', $mine))->assertOk();
        $this->actingAs($this->client)->get(route('conversations.show', $other))->assertForbidden();
    }

    public function test_discuss_button_redirects_to_the_chat(): void
    {
        Livewire::actingAs($this->client)->test(PropertyShow::class, ['property' => $this->property])
            ->call('startConversation')
            ->assertRedirect(route('conversations.show', Conversation::firstOrFail()));
    }

    /* ------------------------------ Liste ------------------------------ */

    public function test_list_shows_last_message_and_unread_badge_sorted_by_activity(): void
    {
        $older = $this->conversation();
        $older->update(['last_message_at' => now()->subDay()]);

        $recentProperty = Property::factory()->create(['title' => 'Villa Cocody récente']);
        $recent = Conversation::factory()->create([
            'property_id' => $recentProperty->id, 'user_id' => $this->client->id,
            'last_message_at' => now()->subMinutes(5), 'client_unread_count' => 2,
        ]);
        Message::factory()->for($recent)->create(['sender_id' => $this->admin->id, 'body' => 'Oui, visite possible samedi.']);

        Livewire::actingAs($this->client)->test(Index::class)
            ->assertSeeInOrder(['Villa Cocody récente', 'Appartement Riviera 3'])
            ->assertSee('Oui, visite possible samedi.')
            ->assertSee('il y a 5 min')
            ->assertSee('2 message(s) non lu(s)', false);
    }

    public function test_empty_state(): void
    {
        Livewire::actingAs($this->client)->test(Index::class)
            ->assertSee('Aucune discussion')
            ->assertSee('Parcourir les annonces');
    }

    /* ------------------------------- Chat ------------------------------- */

    public function test_opening_the_chat_marks_agency_messages_as_read(): void
    {
        Event::fake([MessageRead::class]);

        $conversation = $this->conversation();
        $conversation->update(['client_unread_count' => 2, 'admin_unread_count' => 1]);
        $fromAgency = Message::factory()->for($conversation)->count(2)->create(['sender_id' => $this->admin->id]);
        $fromClient = Message::factory()->for($conversation)->create(['sender_id' => $this->client->id]);

        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $conversation])
            ->assertDontSee('Questions fréquentes'); // le client a déjà écrit : pas de messages rapides

        $this->assertNotNull($fromAgency->first()->fresh()->read_at);
        $this->assertNull($fromClient->fresh()->read_at);          // ses propres messages restent "non lus" par l'agence
        $this->assertSame(0, $conversation->fresh()->client_unread_count);
        $this->assertSame(1, $conversation->fresh()->admin_unread_count);
        Event::assertDispatched(MessageRead::class);
    }

    public function test_client_sends_a_message_and_agency_counter_increments(): void
    {
        Event::fake([MessageSent::class]);
        $conversation = $this->conversation();

        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $conversation])
            ->assertSee('Peut-on visiter cette semaine ?')                 // messages rapides proposés au premier message
            ->call('send', '  Le logement est-il toujours disponible ?  ')
            ->assertReturned(true)
            ->assertDispatched('chat-sent')
            ->assertSee('Le logement est-il toujours disponible ?')
            ->assertDontSee('Questions fréquentes');

        $conversation->refresh();
        $this->assertSame(1, $conversation->admin_unread_count);
        $this->assertNotNull($conversation->last_message_at);
        $this->assertSame('Le logement est-il toujours disponible ?', $conversation->messages()->first()->body);
        Event::assertDispatched(MessageSent::class, fn ($e) => $e->message->conversation_id === $conversation->id);
    }

    public function test_empty_message_is_ignored(): void
    {
        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $this->conversation()])
            ->call('send', '   ')
            ->assertReturned(false);

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_client_cannot_post_in_someone_elses_conversation(): void
    {
        $other = $this->conversation(User::factory()->create()->assignRole(User::ROLE_CLIENT));

        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $other])->assertForbidden();
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_closed_conversation_cannot_receive_client_messages(): void
    {
        $conversation = $this->conversation();
        $conversation->update(['status' => 'fermee']);

        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $conversation])
            ->assertSee('Cette discussion est fermée')
            ->call('send', 'Bonjour ?')
            ->assertForbidden();
    }

    public function test_image_attachment_is_private_and_served_to_participants_only(): void
    {
        $conversation = $this->conversation();

        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $conversation])
            ->set('attachment', UploadedFile::fake()->image('plan.jpg', 800, 600))
            ->call('send', '')
            ->assertReturned(true);

        $message = $conversation->messages()->first();
        $media = $message->attachment();
        $this->assertSame('image', $message->type->value);
        $this->assertSame('local', $media->disk);              // disque privé

        $this->actingAs($this->client)->get($message->attachmentUrl())->assertOk();
        $this->actingAs($this->admin)->get($message->attachmentUrl('thumb'))->assertOk();

        $intruder = User::factory()->create();
        $this->actingAs($intruder)->get($message->attachmentUrl())->assertForbidden();
    }

    public function test_attachment_type_and_size_are_validated(): void
    {
        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $this->conversation()])
            ->set('attachment', UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))
            ->assertSet('attachment', null)
            ->assertDispatched('attachment-rejected')
            ->set('attachment', UploadedFile::fake()->create('enorme.pdf', 11 * 1024, 'application/pdf'))
            ->assertSet('attachment', null);
    }

    public function test_older_messages_are_loaded_by_page(): void
    {
        $conversation = $this->conversation();
        Message::factory()->for($conversation)->count(Show::PAGE_SIZE + 5)->create(['sender_id' => $this->admin->id, 'body' => 'Ancien message']);
        Message::factory()->for($conversation)->create(['sender_id' => $this->admin->id, 'body' => 'Tout dernier message']);

        $component = Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $conversation])
            ->assertSee('Tout dernier message')
            ->assertSee('Messages précédents');

        $this->assertCount(Show::PAGE_SIZE + 1, $component->instance()->messages); // 30 affichés + 1 témoin

        $component->call('loadOlder')
            ->assertSet('limit', Show::PAGE_SIZE * 2)
            ->assertSee('Début de la discussion');
    }

    public function test_read_receipts_are_displayed(): void
    {
        $conversation = $this->conversation();
        Message::factory()->for($conversation)->create(['sender_id' => $this->client->id, 'body' => 'Lu par l’agence', 'read_at' => now()]);

        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $conversation])
            ->assertSee('aria-label="Lu"', false);
    }

    public function test_agency_reply_increments_client_counter(): void
    {
        $conversation = $this->conversation();

        app(MessageService::class)->send($conversation, $this->admin, 'Bonjour, oui il est disponible.');

        $this->assertSame(1, $conversation->fresh()->client_unread_count);
        $this->assertSame(0, $conversation->fresh()->admin_unread_count);
    }
}
