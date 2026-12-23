<?php

namespace Tests\Feature;

use App\Contracts\OtpSender;
use App\Livewire\Auth\AuthModal;
use App\Livewire\Auth\OtpLogin;
use App\Livewire\Pages\Profile;
use App\Models\OtpCode;
use App\Models\Property;
use App\Models\User;
use App\Services\Otp\OtpService;
use App\Support\AuthIntent;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Connexion sans mot de passe par code (OTP) : envoi, expiration, tentatives, limites, création de compte,
 * connexion d'un compte existant, redirection (reprise de « Discuter »), drivers et bascule WhatsApp → SMS.
 */
class OtpLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+2250708123456';

    /** Dernier code « envoyé » (driver log intercepté). */
    private ?string $lastCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        config(['otp.enabled' => true, 'otp.driver' => 'log', 'otp.delivery' => 'sync', 'otp.min_fill_seconds' => 0]);

        Log::listen(function ($event) {
            if (preg_match('/\[OTP\] Code pour \S+ \(\w+\) : (\d{6})/', $event->message, $m)) {
                $this->lastCode = $m[1];
            }
        });
    }

    private function otpForm(array $params = [])
    {
        return Livewire::test(OtpLogin::class, $params)->set('phone', '07 08 12 34 56');
    }

    /* ============================ Envoi ============================ */

    public function test_code_is_sent_hashed_and_logged(): void
    {
        $this->otpForm()->call('sendCode')->assertHasNoErrors()->assertSet('step', 'code');

        $otp = OtpCode::query()->sole();
        $this->assertSame(self::PHONE, $otp->phone);
        $this->assertNotNull($this->lastCode);
        $this->assertNotSame($this->lastCode, $otp->code_hash);         // jamais en clair
        $this->assertTrue(password_verify($this->lastCode, $otp->code_hash));
        $this->assertNotNull($otp->sent_at);
        $this->assertTrue($otp->expires_at->between(now()->addMinutes(4), now()->addMinutes(5)));
    }

    public function test_invalid_numbers_and_bots_are_rejected(): void
    {
        Livewire::test(OtpLogin::class)->set('phone', '06 12 34 56 78')->call('sendCode')->assertHasErrors('phone');
        Livewire::test(OtpLogin::class)->set('phone', '07 08 12 34 56')->set('website', 'spam')->call('sendCode')->assertHasErrors('phone');

        $this->assertDatabaseCount('otp_codes', 0);
    }

    public function test_sending_is_rate_limited_per_phone(): void
    {
        $component = $this->otpForm();
        foreach (range(1, 3) as $i) {
            $component->call('changePhone')->set('phone', '07 08 12 34 56')->call('sendCode')->assertHasNoErrors();
        }

        $component->call('changePhone')->set('phone', '07 08 12 34 56')->call('sendCode')->assertHasErrors('phone');
        $this->assertDatabaseCount('otp_codes', 3);
    }

    /* =========================== Vérification =========================== */

    public function test_existing_account_logs_in_and_is_redirected(): void
    {
        $user = User::factory()->client()->create(['phone' => self::PHONE]);
        $property = Property::factory()->create();

        // Venait de « Discuter » sur une annonce : la discussion s'ouvre après la connexion
        session()->put(AuthIntent::SESSION_KEY, ['action' => 'chat', 'property' => $property->id]);

        $component = $this->otpForm()->call('sendCode');
        $component->set('code', $this->lastCode)->call('verify')->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $conversation = \App\Models\Conversation::query()->where('user_id', $user->id)->sole();
        $component->assertRedirect(route('conversations.show', $conversation));
        $this->assertNotNull(OtpCode::query()->sole()->used_at);           // usage unique
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_new_number_creates_a_client_account_with_name_only(): void
    {
        $component = $this->otpForm()->call('sendCode');
        $component->set('code', $this->lastCode)->call('verify')->assertSet('step', 'name');
        $this->assertGuest();

        $component->set('name', 'Aya Kouamé')->call('createAccount')->assertHasNoErrors()->assertRedirect(route('home'));

        $user = User::query()->where('phone', self::PHONE)->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Aya Kouamé', $user->name);
        $this->assertNull($user->email);
        $this->assertFalse($user->has_password);
        $this->assertTrue($user->hasRole(User::ROLE_CLIENT));
    }

    public function test_account_creation_requires_a_verified_number(): void
    {
        // Étape « nom » forcée sans code vérifié : refusée
        Livewire::test(OtpLogin::class)->set('step', 'name')->set('name', 'Robot')->call('createAccount');

        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_wrong_code_counts_attempts_and_blocks_after_five(): void
    {
        $component = $this->otpForm()->call('sendCode');
        $wrong = $this->lastCode === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $i) {
            $component->set('code', $wrong)->call('verify')->assertHasErrors('code');
        }

        // Même le bon code est refusé après 5 tentatives
        $component->set('code', $this->lastCode)->call('verify')->assertHasErrors('code');
        $this->assertGuest();
        $this->assertSame(5, OtpCode::query()->sole()->attempts);
    }

    public function test_expired_or_reused_code_is_rejected(): void
    {
        User::factory()->client()->create(['phone' => self::PHONE]);
        $component = $this->otpForm()->call('sendCode');

        $this->travel(6)->minutes();
        $component->set('code', $this->lastCode)->call('verify')->assertHasErrors(['code' => 'Ce code a expiré. Demandez un nouveau code.']);
        $this->assertGuest();

        $this->travelBack();
        $service = app(OtpService::class);
        $service->request(self::PHONE, 'sms', '127.0.0.2');
        $code = $this->lastCode;
        $service->verify(self::PHONE, $code);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->verify(self::PHONE, $code);
    }

    public function test_resend_waits_60_seconds(): void
    {
        $component = $this->otpForm()->call('sendCode');
        $component->call('resend', 'sms');
        $this->assertDatabaseCount('otp_codes', 1);   // trop tôt : rien

        $this->travel(61)->seconds();
        $component->call('resend', 'whatsapp');
        $this->assertDatabaseCount('otp_codes', 2);
        $this->assertSame('whatsapp', OtpCode::query()->latest('id')->first()->channel);
    }

    public function test_otp_is_hidden_when_disabled(): void
    {
        config(['otp.enabled' => false]);

        $this->get('/login')->assertOk()->assertDontSee('Avec mon numéro')->assertSee('Mot de passe');
        $this->get('/register')->assertOk()->assertDontSee('Avec mon numéro');
        Livewire::test(AuthModal::class)->call('open', ['action' => 'messages'])->assertDontSee('Avec mon numéro');
        Livewire::test(OtpLogin::class)->assertNotFound();
    }

    /* ============================ Modal ============================ */

    public function test_modal_shows_the_phone_tab_by_default(): void
    {
        Livewire::test(AuthModal::class)->call('open', ['action' => 'messages'])
            ->assertSee('Avec mon numéro')
            ->assertSeeLivewire(OtpLogin::class);

        $this->get('/login')->assertOk()->assertSee('Avec mon numéro')->assertSee('Recevoir mon code');
        $this->get('/register')->assertOk()->assertSee('Avec mon numéro');
    }

    /* ============================ Drivers ============================ */

    public function test_whatsapp_failure_falls_back_to_sms(): void
    {
        config([
            'otp.driver' => 'whatsapp',
            'otp.whatsapp.token' => 'jeton', 'otp.whatsapp.phone_number_id' => '123',
            'otp.sms.url' => 'https://sms.example.test/send', 'otp.sms.api_key' => 'cle',
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template non approuvé']], 400),
            'sms.example.test/*' => Http::response(['status' => 'ok']),
        ]);

        app(OtpService::class)->request(self::PHONE, 'whatsapp', '127.0.0.3');

        $otp = OtpCode::query()->sole();
        $this->assertSame('sms', $otp->sent_via);
        $this->assertNotNull($otp->sent_at);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sms.example.test')
            && $request['to'] === self::PHONE && str_contains($request['message'], 'code de connexion EnPix')
            && $request->header('Authorization')[0] === 'Bearer cle');

        $this->assertSame(['sms' => 1], OtpService::stats()['today']);
    }

    public function test_sms_failure_is_recorded(): void
    {
        config(['otp.driver' => 'sms', 'otp.sms.url' => 'https://sms.example.test/send']);
        Http::fake(['*' => Http::response('erreur', 500)]);

        app(OtpService::class)->request(self::PHONE, 'sms', '127.0.0.4');

        $otp = OtpCode::query()->sole();
        $this->assertNull($otp->sent_at);
        $this->assertNotNull($otp->failed_at);
        $this->assertSame(1, OtpService::stats()['failed_today']);
        $this->assertInstanceOf(OtpSender::class, new \App\Services\Otp\SmsSender(config('otp.sms')));
    }

    /* ============================ Profil ============================ */

    public function test_phone_change_requires_a_code_and_password_is_optional(): void
    {
        $user = User::factory()->client()->create(['phone' => self::PHONE]);
        $user->forceFill(['has_password' => false])->save();

        $component = Livewire::actingAs($user)->test(Profile::class)
            ->call('startPhoneChange')
            ->set('newPhone', '05 44 55 66 77')
            ->call('requestPhoneCode')->assertHasNoErrors()->assertSet('phoneStep', 'code');

        $this->assertSame(self::PHONE, $user->fresh()->phone); // pas encore changé

        $component->set('phoneCode', $this->lastCode)->call('confirmPhone')->assertHasNoErrors();
        $this->assertSame('+2250544556677', $user->fresh()->phone);

        Livewire::actingAs($user->fresh())->test(Profile::class)
            ->set('newPassword', 'MotDePasse2026')
            ->set('newPassword_confirmation', 'MotDePasse2026')
            ->call('setPassword')->assertHasNoErrors();

        $this->assertTrue($user->fresh()->has_password);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('MotDePasse2026', $user->fresh()->password));
    }
}
