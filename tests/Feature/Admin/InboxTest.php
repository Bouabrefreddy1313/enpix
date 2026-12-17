<?php

namespace Tests\Feature\Admin;

use App\Enums\ConversationStatus;
use App\Enums\PropertyStatus;
use App\Livewire\Admin\Inbox\Chat;
use App\Livewire\Admin\Inbox\Details;
use App\Livewire\Admin\Inbox\Index;
use App\Models\ClientNote;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Property;
use App\Models\QuickReply;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InboxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $client;

    private Property $property;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        config(['media-library.queue_conversions_by_default' => false]);

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
        $this->client = User::factory()->create(['name' => 'Aya Kouamé', 'phone' => '+2250708123456', 'email' => 'aya@example.com'])->assignRole(User::ROLE_CLIENT);
        $this->property = Property::factory()->create(['title' => 'Villa Riviera Golf']);
        $this->conversation = Conversation::factory()->create([
            'property_id' => $this->property->id,
            'user_id' => $this->client->id,
            'last_message_at' => now()->subMinutes(10),
            'admin_unread_count' => 2,
        ]);
        Message::factory()->for($this->conversation)->count(2)->create(['sender_id' => $this->client->id, 'body' => 'Peut-on visiter samedi ?']);
    }

    /* ------------------------------ Accès ------------------------------ */

    public function test_only_admins_access_the_inbox(): void
    {
        $this->get(route('admin.conversations.index'))->assertRedirect(route('login'));
        $this->actingAs($this->client)->get(route('admin.conversations.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.conversations.index'))->assertOk()->assertSee('Aya Kouamé');
    }

    public function test_deep_link_opens_the_conversation_with_chat_and_details(): void
    {
        $this->actingAs($this->admin)->get(route('admin.conversations.index', ['c' => $this->conversation->id]))
            ->assertOk()
            ->assertSeeLivewire(Chat::class)
            ->assertSeeLivewire(Details::class)
            ->assertSee('Peut-on visiter samedi ?');

        // Panneau d'infos (chargé en différé) : téléphone cliquable et WhatsApp
        Livewire::actingAs($this->admin)->test(Details::class, ['conversation' => $this->conversation])
            ->assertSee('tel:+2250708123456', false)
            ->assertSee('wa.me/2250708123456', false);

        // Ouvrir le chat marque les messages du client comme lus
        $this->assertSame(0, $this->conversation->fresh()->admin_unread_count);
    }

    /* ------------------------------ Liste ------------------------------ */

    public function test_tabs_search_and_property_filter(): void
    {
        $other = User::factory()->create(['name' => 'Koffi Yao', 'phone' => '+2250544332211'])->assignRole(User::ROLE_CLIENT);
        $otherProperty = Property::factory()->create();
        Conversation::factory()->create(['property_id' => $otherProperty->id, 'user_id' => $other->id, 'status' => ConversationStatus::Fermee, 'admin_unread_count' => 0]);

        Livewire::actingAs($this->admin)->test(Index::class)
            ->assertSee('Aya Kouamé')->assertSee('Koffi Yao')
            ->set('tab', 'non-lues')->assertSee('Aya Kouamé')->assertDontSee('Koffi Yao')
            ->set('tab', 'fermees')->assertSee('Koffi Yao')->assertDontSee('Aya Kouamé')
            ->set('tab', 'toutes')
            ->set('search', '0544')->assertSee('Koffi Yao')->assertDontSee('Aya Kouamé')       // téléphone sans espaces
            ->set('search', $this->property->reference)->assertSee('Aya Kouamé')->assertDontSee('Koffi Yao')
            ->set('search', '')
            ->set('property', (string) $otherProperty->id)->assertSee('Koffi Yao')->assertDontSee('Aya Kouamé');
    }

    /* ------------------------------ Chat ------------------------------ */

    public function test_admin_replies_and_client_counter_increments(): void
    {
        Livewire::actingAs($this->admin)->test(Chat::class, ['conversation' => $this->conversation])
            ->call('send', 'Bonjour, oui le bien est toujours disponible.')
            ->assertReturned(true)
            ->assertDispatched('conversation-updated');

        $this->assertSame(1, $this->conversation->fresh()->client_unread_count);
    }

    public function test_quick_replies_can_be_saved_and_deleted(): void
    {
        $component = Livewire::actingAs($this->admin)->test(Chat::class, ['conversation' => $this->conversation])
            ->call('saveQuickReply', 'Quand souhaitez-vous visiter ?');

        $reply = QuickReply::firstWhere('body', 'Quand souhaitez-vous visiter ?');
        $this->assertNotNull($reply);
        $component->assertSee('Quand souhaitez-vous visiter ?')
            ->call('saveQuickReply', 'Quand souhaitez-vous visiter ?')
            ->assertDispatched('toast', message: 'Cette réponse rapide existe déjà.')
            ->call('deleteQuickReply', $reply->id);

        $this->assertModelMissing($reply);
    }

    public function test_admin_sends_property_photos_as_private_attachments(): void
    {
        $cover = $this->property->addMedia(UploadedFile::fake()->image('cover.jpg', 800, 600))->toMediaCollection('cover');
        $photo = $this->property->addMedia(UploadedFile::fake()->image('salon.jpg', 800, 600))->toMediaCollection('images');
        $foreign = Property::factory()->create()->addMedia(UploadedFile::fake()->image('x.jpg'))->toMediaCollection('images');

        Livewire::actingAs($this->admin)->test(Chat::class, ['conversation' => $this->conversation])
            ->call('sendPropertyPhotos', [$cover->id, $photo->id, $foreign->id]);

        $messages = $this->conversation->messages()->where('sender_id', $this->admin->id)->get();
        $this->assertCount(2, $messages);                       // la photo d'un autre bien est ignorée
        $this->assertSame('local', $messages->first()->attachment()->disk);
        $this->assertSame(2, $this->conversation->fresh()->client_unread_count);
        $this->assertTrue($this->property->fresh()->getFirstMedia('cover')->exists); // l'original reste sur l'annonce
    }

    /* ----------------------------- Infos ----------------------------- */

    public function test_private_note_is_saved_and_never_shown_to_the_client(): void
    {
        Livewire::actingAs($this->admin)->test(Details::class, ['conversation' => $this->conversation])
            ->set('note', 'Budget max 450 000, disponible le week-end')
            ->assertSet('noteSavedAt', now()->format('H:i'));

        $this->assertSame('Budget max 450 000, disponible le week-end', ClientNote::firstWhere('user_id', $this->client->id)->body);

        $this->actingAs($this->client)->get(route('conversations.show', $this->conversation))
            ->assertOk()->assertDontSee('Budget max 450 000');
    }

    public function test_property_status_can_be_changed_from_the_panel(): void
    {
        Livewire::actingAs($this->admin)->test(Details::class, ['conversation' => $this->conversation])
            ->set('propertyStatus', 'reserve')
            ->assertDispatched('toast');

        $this->assertSame(PropertyStatus::Reserve, $this->property->fresh()->status);
    }

    public function test_close_reopen_and_mark_unread(): void
    {
        $this->conversation->update(['admin_unread_count' => 0]);
        $this->conversation->messages()->update(['read_at' => now()]);

        $details = Livewire::actingAs($this->admin)->test(Details::class, ['conversation' => $this->conversation])
            ->call('close')
            ->assertDispatched('conversation-status-changed');
        $this->assertSame(ConversationStatus::Fermee, $this->conversation->fresh()->status);

        $details->call('reopen');
        $this->assertSame(ConversationStatus::Ouverte, $this->conversation->fresh()->status);

        $details->call('markUnread')
            ->assertDispatched('conversation-marked-unread')
            ->assertDispatched('unread-changed');
        $this->assertSame(1, $this->conversation->fresh()->admin_unread_count);
        $this->assertNotNull($this->conversation->messages()->first()->read_at); // ✓✓ du client inchangés
    }

    public function test_livewire_actions_of_admin_components_are_refused_to_clients(): void
    {
        Livewire::actingAs($this->client)->test(Details::class, ['conversation' => $this->conversation])->assertForbidden();
        Livewire::actingAs($this->client)->test(Chat::class, ['conversation' => $this->conversation])->assertForbidden();
    }
}
