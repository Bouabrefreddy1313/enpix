<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    /** Formulaire rempli avec des valeurs valides (surcharges possibles). */
    private function filledForm(array $overrides = [])
    {
        $component = Volt::test('auth.register')->call('choose', 'client');
        $this->travel(3)->seconds(); // délai minimal anti-robot

        foreach (array_merge([
            'name' => 'Test User',
            'phone' => '07 08 12 34 56',
            'email' => 'test@example.com',
            'password' => 'Password1',
            'password_confirmation' => 'Password1',
            'terms' => true,
        ], $overrides) as $field => $value) {
            $component->set('form.'.$field, $value);
        }

        return $component;
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        // Étape 1 : choix du type de compte
        $this->get('/register')
            ->assertOk()
            ->assertSee('Je cherche un logement')
            ->assertSee('Je mets un logement en location');

        // Étape 2 : formulaire
        Volt::test('auth.register')->call('choose', 'client')
            ->assertSee('+225')
            ->assertSee('inputmode="tel"', false)
            ->assertSee(route('legal.terms'))
            ->assertSee(route('legal.privacy'));
    }

    public function test_new_users_can_register(): void
    {
        $this->filledForm()
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('home', absolute: false));

        $this->assertAuthenticated();

        $user = User::where('email', 'test@example.com')->first();
        $this->assertSame('+2250708123456', $user->phone);
        $this->assertTrue($user->hasRole(User::ROLE_CLIENT));
        $this->assertSame('Bienvenue sur '.config('app.name').', Test !', session('toast')['message']);
    }

    public function test_phone_must_be_a_valid_ivorian_mobile_number(): void
    {
        foreach (['12345', '27 22 44 55 66', '09 08 12 34 56'] as $phone) {
            $this->filledForm(['phone' => $phone])->call('register')->assertHasErrors('form.phone');
        }

        $this->assertGuest();
    }

    public function test_phone_and_email_must_be_unique(): void
    {
        User::factory()->create(['phone' => '+2250708123456', 'email' => 'deja@example.com']);

        $this->filledForm(['phone' => '+225 07 08 12 34 56', 'email' => 'DEJA@example.com'])
            ->call('register')
            ->assertHasErrors(['form.phone', 'form.email'])
            ->assertSee('Ce numéro est déjà associé à un compte.');

        $this->assertGuest();
    }

    public function test_password_strength_confirmation_and_terms_are_required(): void
    {
        $this->filledForm(['password' => 'password', 'password_confirmation' => 'autre', 'terms' => false])
            ->call('register')
            ->assertHasErrors(['form.password', 'form.password_confirmation', 'form.terms']);

        $this->assertGuest();
    }

    public function test_fields_are_validated_when_leaving_them(): void
    {
        Volt::test('auth.register')
            ->call('choose', 'client')
            ->set('form.name', 'Al')
            ->assertHasErrors('form.name')
            ->assertSee('aria-invalid="true"', false)
            ->set('form.name', 'Aya Kouamé')
            ->assertHasNoErrors('form.name')
            ->assertSet('form.checked.name', true);
    }

    public function test_honeypot_blocks_bots(): void
    {
        $this->filledForm(['website' => 'http://spam.example'])
            ->call('register')
            ->assertHasErrors('form.general');

        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }
}
