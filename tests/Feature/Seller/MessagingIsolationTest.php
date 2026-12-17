<?php

namespace Tests\Feature\Seller;

use App\Enums\ConversationType;
use App\Enums\PropertyStatus;
use App\Livewire\Admin\Inbox\Details;
use App\Livewire\Admin\Inbox\Index as AdminInbox;
use App\Livewire\Conversations\Index as ConversationList;
use App\Livewire\Conversations\Show as ConversationShow;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;
use App\Services\MessageService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Règle d'or : aucune communication directe vendeur ↔ client. L'admin est toujours l'intermédiaire.
 */
class MessagingIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $seller;

    private User $client;

    private Property $property;

    private Conversation $clientThread;

    private Conversation $sellerThread;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->seller = User::factory()->seller()->create(['name' => 'Koffi Vendeur']);
        $this->client = User::factory()->client()->create(['name' => 'Aya Cliente', 'phone' => '+2250708123456']);

        $this->property = Property::factory()->create(['user_id' => $this->seller->id, 'status' => PropertyStatus::Publie]);

        $this->clientThread = Conversation::factory()->create([
            'type' => ConversationType::ClientAdmin, 'user_id' => $this->client->id, 'property_id' => $this->property->id,
        ]);
        $this->sellerThread = Conversation::factory()->create([
            'type' => ConversationType::VendeurAdmin, 'user_id' => $this->seller->id, 'property_id' => $this->property->id,
        ]);
    }

    public function test_seller_cannot_read_a_client_conversation_even_on_his_own_property(): void
    {
        $this->actingAs($this->seller)->get(route('conversations.show', $this->clientThread))->assertForbidden();
        $this->assertFalse($this->seller->can('view', $this->clientThread));
        $this->assertFalse($this->seller->can('reply', $this->clientThread));
    }

    public function test_client_cannot_read_a_seller_conversation(): void
    {
        $this->actingAs($this->client)->get(route('conversations.show', $this->sellerThread))->assertForbidden();
        $this->assertFalse($this->client->can('view', $this->sellerThread));
    }

    public function test_each_participant_reads_only_his_own_circuit(): void
    {
        $this->actingAs($this->seller)->get(route('conversations.show', $this->sellerThread))->assertOk();
        $this->actingAs($this->client)->get(route('conversations.show', $this->clientThread))->assertOk();

        // Un autre client ne lit pas la conversation d'un client
        $otherClient = User::factory()->client()->create();
        $this->actingAs($otherClient)->get(route('conversations.show', $this->clientThread))->assertForbidden();

        // Listes : chacun ne voit que ses conversations de son circuit
        Livewire::actingAs($this->seller)->test(ConversationList::class)
            ->assertViewHas('conversations', fn () => true);
        $this->assertSame([$this->sellerThread->id], Conversation::query()->forClient($this->seller)->pluck('id')->all());
        $this->assertSame([$this->clientThread->id], Conversation::query()->forClient($this->client)->pluck('id')->all());
    }

    public function test_client_sees_enpix_and_never_the_seller(): void
    {
        app(MessageService::class)->send($this->clientThread, $this->admin, 'Bonjour, la visite est possible samedi.');

        $this->actingAs($this->client)->get(route('conversations.show', $this->clientThread))
            ->assertOk()
            ->assertSee(config('app.name'))
            ->assertDontSee('Koffi Vendeur')
            ->assertDontSee($this->seller->email);
    }

    public function test_seller_never_sees_the_client(): void
    {
        app(MessageService::class)->send($this->clientThread, $this->client, 'Je suis intéressée');

        $this->actingAs($this->seller)->get(route('seller.properties.show', $this->property))
            ->assertOk()
            ->assertSee('Intéressés')
            ->assertDontSee('Aya Cliente')
            ->assertDontSee('Je suis intéressée');

        $this->actingAs($this->seller)->get(route('conversations.index'))
            ->assertOk()
            ->assertDontSee('Aya Cliente');
    }

    public function test_admin_sees_both_circuits_and_the_seller_only_in_the_admin_panel(): void
    {
        Livewire::actingAs($this->admin)->test(AdminInbox::class)
            ->assertSee('Aya Cliente')->assertDontSee('Koffi Vendeur')
            ->set('type', 'vendeur_admin')
            ->assertSee('Koffi Vendeur')->assertDontSee('Aya Cliente');

        // Panneau d'infos d'une conversation client : vendeur du bien (admin uniquement) + bouton de contact
        Livewire::actingAs($this->admin)->test(Details::class, ['conversation' => $this->clientThread])
            ->assertSee('Koffi Vendeur')
            ->assertSee('Contacter le vendeur à propos de ce bien');
    }

    public function test_admin_contacts_the_seller_about_a_property(): void
    {
        $this->sellerThread->delete();

        $this->actingAs($this->admin)
            ->post(route('admin.conversations.contact-seller', $this->property))
            ->assertRedirect();

        $thread = Conversation::query()->where('type', ConversationType::VendeurAdmin)->sole();
        $this->assertSame($this->seller->id, $thread->user_id);
        $this->assertSame($this->property->id, $thread->property_id);

        // Idempotent : une seule conversation par bien
        $this->actingAs($this->admin)->post(route('admin.conversations.contact-seller', $this->property));
        $this->assertSame(1, Conversation::query()->where('type', ConversationType::VendeurAdmin)->count());

        // Ni un client ni le vendeur ne peuvent utiliser cette route
        $this->actingAs($this->client)->post(route('admin.conversations.contact-seller', $this->property))->assertForbidden();
        $this->actingAs($this->seller)->post(route('admin.conversations.contact-seller', $this->property))->assertForbidden();
    }

    public function test_seller_writes_to_the_agency_but_never_to_a_client(): void
    {
        // Support général
        $this->actingAs($this->seller)->post(route('seller.contact'))->assertRedirect();
        $support = Conversation::query()->where('type', ConversationType::VendeurAdmin)->whereNull('property_id')->sole();
        $this->assertSame($this->seller->id, $support->user_id);

        // À propos de l'annonce d'un autre vendeur : interdit
        $foreign = Property::factory()->create(['user_id' => User::factory()->seller()->create()->id]);
        $this->actingAs($this->seller)->post(route('seller.contact', $foreign))->assertForbidden();

        // Un vendeur ne peut pas ouvrir de conversation client sur une annonce
        $this->assertFalse($this->seller->can('start', [Conversation::class, $foreign]));
        $this->assertTrue($this->client->can('start', [Conversation::class, $this->property]));
    }

    public function test_seller_message_reaches_only_the_admins(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        app(MessageService::class)->send($this->sellerThread, $this->seller, 'Le client peut visiter jeudi.');

        \Illuminate\Support\Facades\Notification::assertSentTo($this->admin, \App\Notifications\NewMessageReceived::class);
        \Illuminate\Support\Facades\Notification::assertNotSentTo($this->client, \App\Notifications\NewMessageReceived::class);

        $this->sellerThread->refresh();
        $this->assertSame(1, $this->sellerThread->admin_unread_count);

        // Le chat du vendeur fonctionne avec la même logique
        Livewire::actingAs($this->seller)->test(ConversationShow::class, ['conversation' => $this->sellerThread])
            ->assertSee('Le client peut visiter jeudi.');
    }
}
