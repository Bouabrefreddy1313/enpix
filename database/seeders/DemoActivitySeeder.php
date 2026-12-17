<?php

namespace Database\Seeders;

use App\Enums\PropertyStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\PageVisit;
use App\Models\Property;
use App\Models\User;
use Database\Factories\MessageFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Données de démonstration (hors production) : clients, favoris, conversations, visites.
 * Utile pour développer la messagerie et le tableau de bord statistiques.
 */
class DemoActivitySeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@immo.ci')->firstOrFail();
        $properties = Property::query()->where('status', PropertyStatus::Publie)->get();

        if ($properties->isEmpty()) {
            return;
        }

        // Clients
        $clients = User::factory()->count(8)->create()
            ->each(fn (User $user) => $user->assignRole(User::ROLE_CLIENT));

        $clients->first()->update(['name' => 'Client Démo', 'email' => 'client@immo.ci']);

        // Favoris
        foreach ($clients as $client) {
            $client->favorites()->syncWithoutDetaching($properties->random(min(3, $properties->count()))->pluck('id'));
        }

        // Conversations (un client + un bien)
        foreach ($clients->take(6) as $i => $client) {
            $property = $properties[$i % $properties->count()];
            $this->conversation($client, $admin, $property, unreadForAdmin: $i % 2 === 0);
        }

        $this->visits($properties, $clients);
    }

    private function conversation(User $client, User $admin, Property $property, bool $unreadForAdmin): void
    {
        $conversation = Conversation::factory()->for($property)->for($client, 'client')->create();

        $count = fake()->numberBetween(2, 5);
        $at = now()->subDays(fake()->numberBetween(1, 15))->subHours(fake()->numberBetween(0, 12));
        $last = null;

        for ($n = 0; $n < $count; $n++) {
            $fromClient = $n % 2 === 0;
            $isLast = $n === $count - 1;
            $at = $at->copy()->addMinutes(fake()->numberBetween(5, 240));

            $last = Message::factory()->for($conversation)->create([
                'sender_id' => $fromClient ? $client->id : $admin->id,
                'body' => fake()->randomElement($fromClient ? MessageFactory::CLIENT_LINES : MessageFactory::ADMIN_LINES),
                // Le dernier message du client reste non lu pour simuler une demande en attente
                'read_at' => ($isLast && $fromClient && $unreadForAdmin) ? null : $at->copy()->addMinutes(3),
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }

        $conversation->forceFill([
            'last_message_at' => $last->created_at,
            'admin_unread_count' => $conversation->messages()->whereNull('read_at')->where('sender_id', $client->id)->count(),
            'client_unread_count' => $conversation->messages()->whereNull('read_at')->where('sender_id', $admin->id)->count(),
        ])->saveQuietly();
    }

    private function visits($properties, $clients): void
    {
        // ~900 visites sur 30 jours, dont 65 % sur des fiches annonces
        $visitorPool = collect(range(1, 250))->map(fn () => (string) \Illuminate\Support\Str::uuid());

        $rows = PageVisit::factory()->count(900)->make()->map(function (PageVisit $visit) use ($properties, $clients, $visitorPool) {
            $onProperty = fake()->boolean(65);
            $property = $onProperty ? $properties->random() : null;
            $user = fake()->boolean(10) ? $clients->random() : null;

            return [
                ...$visit->getAttributes(),
                'visitor_id' => $visitorPool->random(),
                'user_id' => $user?->id,
                'property_id' => $property?->id,
                'url' => $property ? url('/annonces/'.$property->slug) : url(fake()->randomElement(['/', '/', '/recherche', '/favoris'])),
                'route_name' => $property ? 'properties.show' : 'home',
            ];
        });

        foreach ($rows->chunk(300) as $chunk) {
            PageVisit::query()->insert($chunk->values()->all());
        }

        // views_count cohérent avec les visites enregistrées
        DB::table('properties')->update([
            'views_count' => DB::raw('(select count(*) from page_visits where page_visits.property_id = properties.id)'),
        ]);
    }
}
