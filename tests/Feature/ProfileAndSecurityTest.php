<?php

namespace Tests\Feature;

use App\Livewire\Auth\AuthModal;
use App\Livewire\Conversations\Show;
use App\Livewire\Pages\Home;
use App\Livewire\Pages\Profile;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;
use App\Services\MessageService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        config(['media-library.queue_conversions_by_default' => false]);

        $this->seed(RoleSeeder::class);
        $this->client = User::factory()->create(['name' => 'Aya Kouamé', 'phone' => '+2250708123456'])->assignRole(User::ROLE_CLIENT);
    }

    /* ============================== Profil ============================== */

    public function test_profile_requires_login_and_shows_the_summary(): void
    {
        $this->get(route('profile'))->assertRedirect(route('login'));

        $this->client->favorites()->attach(Property::factory()->create(['title' => 'Villa préférée']));
        Conversation::factory()->create(['user_id' => $this->client->id, 'client_unread_count' => 2]);

        $this->actingAs($this->client)->get(route('profile'))
            ->assertOk()
            ->assertSee('Aya Kouamé')
            ->assertSee('Villa préférée')
            ->assertSee('Se déconnecter')
            ->assertSee('Supprimer mon compte');
    }

    public function test_client_updates_his_information(): void
    {
        $other = User::factory()->create(['phone' => '+2250544332211']);

        // Connexion par code désactivée (par défaut) : le numéro se modifie directement dans le formulaire
        Livewire::actingAs($this->client)->test(Profile::class)
            ->set('phone', '0544332211')
            ->call('save')
            ->assertHasErrors('phone')                           // numéro d'un autre compte
            ->set('phone', '01 02 03 04 05')
            ->set('name', 'Aya K.')
            ->set('email', 'nouvelle@example.com')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('phone', '01 02 03 04 05');

        $this->client->refresh();
        $this->assertSame('Aya K.', $this->client->name);
        $this->assertNull($this->client->email_verified_at); // nouvel e-mail à revérifier
    }

    public function test_avatar_is_reencoded_to_webp_with_a_random_name(): void
    {
        Livewire::actingAs($this->client)->test(Profile::class)
            ->set('avatar', UploadedFile::fake()->image('ma-photo.png', 800, 600))
            ->assertHasNoErrors();

        $path = $this->client->fresh()->avatar;
        $this->assertMatchesRegularExpression('#^avatars/[A-Za-z0-9]{40}\.webp$#', $path);
        Storage::disk('public')->assertExists($path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([256, 256], [$w, $h]);

        Livewire::actingAs($this->client)->test(Profile::class)->call('removeAvatar');
        Storage::disk('public')->assertMissing($path);
        $this->assertNull($this->client->fresh()->avatar);
    }

    public function test_avatar_must_be_a_real_image(): void
    {
        // Script PHP déguisé en image : refusé (type réel détecté dans le contenu)
        $path = tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($path, '<?php echo "pas une image"; ?>');
        $fake = new \Illuminate\Http\Testing\File('avatar.jpg', fopen($path, 'r'));

        Livewire::actingAs($this->client)->test(Profile::class)
            ->set('avatar', $fake)
            ->assertHasErrors('avatar');

        $this->assertNull($this->client->fresh()->avatar);
    }

    public function test_account_deletion_removes_data_and_files(): void
    {
        $conversation = Conversation::factory()->create(['user_id' => $this->client->id]);
        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $conversation])
            ->set('attachment', UploadedFile::fake()->image('plan.jpg'))
            ->call('send', 'Voici le plan');
        $attachment = $conversation->messages()->first()->attachment();
        $this->assertFileExists($attachment->getPath());

        Livewire::actingAs($this->client)->test(Profile::class)
            ->set('deletePassword', 'mauvais')
            ->call('deleteAccount')
            ->assertHasErrors('deletePassword')
            ->set('deletePassword', 'password')
            ->call('deleteAccount')
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertModelMissing($this->client);
        $this->assertModelMissing($conversation);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('media', 0);
        $this->assertFileDoesNotExist($attachment->getPath());
    }

    public function test_admin_account_cannot_be_deleted_from_the_profile(): void
    {
        $admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);

        Livewire::actingAs($admin)->test(Profile::class)
            ->set('deletePassword', 'password')
            ->call('deleteAccount')
            ->assertForbidden();

        $this->assertModelExists($admin);
    }

    /* ============================== Sécurité ============================== */

    public function test_security_headers_are_sent(): void
    {
        $response = $this->get(route('home'));

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Powered-By');
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
        $response->assertHeaderMissing('Content-Security-Policy'); // désactivée hors production

        config(['immo.security.csp' => true]);
        $csp = $this->get(route('home'))->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString('https://www.openstreetmap.org', $csp);
    }

    public function test_honeypot_and_minimum_delay_block_bots(): void
    {
        $component = $this->openedModal();
        $this->travel(5)->seconds();

        $this->fillRegistration($component->set('register.website', 'http://spam.example'), 'bot@example.com')   // champ piège rempli
            ->call('signUp')
            ->assertHasErrors('register.general');

        // Envoi instantané (aucun humain ne remplit le formulaire en moins de 2 s)
        $this->fillRegistration($this->openedModal(), 'bot2@example.com')
            ->call('signUp')
            ->assertHasErrors('register.general');

        $this->assertDatabaseMissing('users', ['email' => 'bot@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'bot2@example.com']);
    }

    public function test_registrations_are_rate_limited_per_ip(): void
    {
        foreach (range(1, 5) as $i) {
            RateLimiter::hit('register:127.0.0.1', 3600);
        }

        $component = $this->openedModal();
        $this->travel(5)->seconds();

        $this->fillRegistration($component, 'koffi@example.com')
            ->call('signUp')
            ->assertHasErrors('register.general');

        $this->assertDatabaseMissing('users', ['email' => 'koffi@example.com']);
    }

    private function openedModal()
    {
        return Livewire::test(AuthModal::class)->call('open', ['tab' => 'register']);
    }

    private function fillRegistration($component, string $email)
    {
        return $component->set('register.name', 'Robot Test')->set('register.phone', '0708123499')->set('register.email', $email)
            ->set('register.password', 'Password1')->set('register.password_confirmation', 'Password1')->set('register.terms', true);
    }

    public function test_messages_are_rate_limited_and_escaped(): void
    {
        $conversation = Conversation::factory()->create(['user_id' => $this->client->id]);
        $component = Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $conversation]);

        $component->call('send', '<script>alert("xss")</script>')
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);

        foreach (range(2, 20) as $i) {
            $component->call('send', "Message {$i}");
        }
        $component->call('send', 'Message de trop')->assertReturned(false);

        $this->assertSame(20, $conversation->messages()->count());
    }

    public function test_attachment_with_a_misleading_extension_is_rejected(): void
    {
        $conversation = Conversation::factory()->create(['user_id' => $this->client->id]);

        Livewire::actingAs($this->client)->test(Show::class, ['conversation' => $conversation])
            ->set('attachment', UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;'))
            ->assertSet('attachment', null)
            ->assertDispatched('attachment-rejected');
    }

    public function test_storage_forbids_script_execution(): void
    {
        $rules = file_get_contents(storage_path('app/public/.htaccess'));

        $this->assertStringContainsString('php_flag engine off', $rules);
        $this->assertStringContainsString('Require all denied', $rules);
        $this->assertStringContainsString('Require all denied', file_get_contents(storage_path('app/private/.htaccess')));
    }

    /* ============================ Performance ============================ */

    public function test_home_counters_are_cached_and_refreshed_when_a_property_changes(): void
    {
        Cache::flush();
        Property::factory()->create(['commune' => 'Cocody', 'type' => 'villa']);

        $this->assertSame(1, Livewire::test(Home::class)->instance()->totalPublished);
        $this->assertTrue(Cache::has('home:category-counts'));

        Property::factory()->create(['commune' => 'Cocody', 'type' => 'villa']); // invalide le cache
        $this->assertFalse(Cache::has('home:category-counts'));
        $this->assertSame(2, Livewire::test(Home::class)->instance()->totalPublished);
    }

    public function test_responsive_images_use_srcset(): void
    {
        foreach (Property::factory()->count(3)->create() as $property) { // les 2 premières cartes sont "eager"
            $property->addMedia(UploadedFile::fake()->image('cover.jpg', 1800, 1350))->toMediaCollection('cover');
        }

        $html = $this->get(route('properties.index'))->getContent();

        $this->assertMatchesRegularExpression('#srcset="[^"]+-thumb\.webp 400w, [^"]+-card\.webp 800w, [^"]+-large\.webp 1600w"#', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('decoding="async"', $html);
    }
}
