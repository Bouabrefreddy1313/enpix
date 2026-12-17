<?php

namespace Tests\Feature\Auth;

use App\Enums\PropertyStatus;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt as LivewireVolt;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Bon retour')
            ->assertSee('E-mail ou numéro de téléphone')
            ->assertSee('Trouvez votre futur chez-vous à Abidjan')
            ->assertDontSee('aria-label="Navigation"', false); // pas de barre d'onglets
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = LivewireVolt::test('auth.login')
            ->set('form.identifier', $user->email)
            ->set('form.password', 'password')
            ->call('login');

        $response
            ->assertHasNoErrors()
            ->assertRedirect(route('home', absolute: false));

        $this->assertAuthenticated();
    }

    public function test_users_can_authenticate_with_their_phone_number(): void
    {
        $user = User::factory()->create(['phone' => '+2250708123456']);

        foreach (['07 08 12 34 56', '+225 07 08 12 34 56', '0708123456'] as $phone) {
            LivewireVolt::test('auth.login')
                ->set('form.identifier', $phone)
                ->set('form.password', 'password')
                ->call('login')
                ->assertHasNoErrors();

            $this->assertAuthenticatedAs($user);
            auth()->logout();
        }
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        LivewireVolt::test('auth.login')
            ->set('form.identifier', $user->email)
            ->set('form.password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('form.general')
            ->assertDispatched('auth-failed')
            ->assertSee('Identifiants incorrects');

        $this->assertGuest();
    }

    public function test_an_invalid_identifier_is_reported_on_the_field(): void
    {
        LivewireVolt::test('auth.login')
            ->set('form.identifier', 'pas un identifiant')
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasErrors('form.identifier');
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();
        $component = LivewireVolt::test('auth.login')->set('form.identifier', $user->email);

        foreach (range(1, 5) as $i) {
            $component->set('form.password', 'mauvais')->call('login');
        }

        $component->set('form.password', 'password')->call('login')->assertHasErrors('form.general');
        $this->assertGuest();
    }

    public function test_admin_is_redirected_to_the_dashboard(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);

        LivewireVolt::test('auth.login')
            ->set('form.identifier', $admin->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_discuss_intent_opens_the_conversation_after_login(): void
    {
        $this->seed(RoleSeeder::class);
        $client = User::factory()->create()->assignRole(User::ROLE_CLIENT);
        $property = Property::factory()->create(['status' => PropertyStatus::Publie, 'published_at' => now()->subDay()]);

        $this->get(route('login', ['action' => 'chat', 'property' => $property->id]))->assertOk();
        $this->assertSame(['action' => 'chat', 'property' => $property->id], session('auth.intent'));

        $component = LivewireVolt::test('auth.login')
            ->set('form.identifier', $client->email)
            ->set('form.password', 'password')
            ->call('login');

        $conversation = Conversation::where('user_id', $client->id)->where('property_id', $property->id)->sole();
        $component->assertRedirect(route('conversations.show', $conversation));
        $this->assertNull(session('auth.intent'));
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
