<?php

namespace App\Services\Otp;

use App\Contracts\OtpSender;
use App\Jobs\SendOtpCode;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Codes à usage unique : génération (haché en base), limites d'envoi, envoi par le driver configuré
 * (log | sms | whatsapp, bascule WhatsApp → SMS), vérification (5 min, 5 tentatives, usage unique).
 */
class OtpService
{
    public const LOGIN = 'login';

    public const VERIFY_PHONE = 'verify_phone';

    /** Canaux proposés à l'utilisateur. */
    public function channels(): array
    {
        return match (config('otp.driver')) {
            'log' => ['sms', 'whatsapp'],
            'whatsapp' => WhatsAppSender::configured() ? ['sms', 'whatsapp'] : ['sms'],
            default => ['sms'],
        };
    }

    /**
     * Crée un code et l'envoie.
     *
     * @throws ValidationException (clé "phone") si une limite est atteinte
     */
    public function request(string $phone, string $channel = 'sms', ?string $ip = null, string $purpose = self::LOGIN, ?User $user = null): OtpCode
    {
        $channel = in_array($channel, $this->channels(), true) ? $channel : 'sms';
        $limits = config('otp.limits');
        $phoneKey = 'otp:phone:'.$phone;
        $ipKey = 'otp:ip:'.($ip ?? 'unknown');

        foreach ([[$phoneKey, $limits['per_phone']], [$ipKey, $limits['per_ip']]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

                throw ValidationException::withMessages(['phone' => "Trop de demandes de code. Réessayez dans {$minutes} min."]);
            }
        }

        RateLimiter::hit($phoneKey, $limits['per_phone_minutes'] * 60);
        RateLimiter::hit($ipKey, $limits['per_ip_minutes'] * 60);

        // Un seul code valide à la fois par numéro et par usage
        OtpCode::query()->where('phone', $phone)->where('purpose', $purpose)->whereNull('used_at')
            ->where('expires_at', '>', now())->update(['expires_at' => now()]);

        $code = str_pad((string) random_int(0, 10 ** config('otp.length') - 1), config('otp.length'), '0', STR_PAD_LEFT);

        $otp = OtpCode::query()->create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'purpose' => $purpose,
            'user_id' => $user?->id,
            'channel' => $channel,
            'expires_at' => now()->addSeconds(config('otp.ttl_seconds')),
            'ip' => $ip,
        ]);

        $this->dispatch($otp, $code);

        return $otp;
    }

    /**
     * Vérifie le code (usage unique). Message d'erreur précis sinon.
     *
     * @throws ValidationException (clé "code")
     */
    public function verify(string $phone, string $code, string $purpose = self::LOGIN, ?User $user = null): OtpCode
    {
        $otp = OtpCode::query()->where('phone', $phone)->where('purpose', $purpose)->whereNull('used_at')
            ->when($user, fn ($q) => $q->where('user_id', $user->id))
            ->latest('id')->first();

        $fail = fn (string $message) => throw ValidationException::withMessages(['code' => $message]);

        if (! $otp || $otp->isExpired()) {
            $fail('Ce code a expiré. Demandez un nouveau code.');
        }

        if ($otp->attempts >= config('otp.max_attempts')) {
            $fail('Trop de tentatives. Demandez un nouveau code.');
        }

        // Incrément atomique : pas de contournement par requêtes simultanées
        OtpCode::query()->whereKey($otp->id)->increment('attempts');
        $attempts = $otp->attempts + 1;

        if (! preg_match('/^\d{'.config('otp.length').'}$/', $code) || ! Hash::check($code, $otp->code_hash)) {
            $left = config('otp.max_attempts') - $attempts;
            $fail($left > 0 ? "Code incorrect. Il vous reste {$left} essai".($left > 1 ? 's' : '').'.' : 'Trop de tentatives. Demandez un nouveau code.');
        }

        $used = OtpCode::query()->whereKey($otp->id)->whereNull('used_at')->update(['used_at' => now()]);
        if ($used === 0) {
            $fail('Ce code a déjà été utilisé. Demandez un nouveau code.');
        }

        return $otp->refresh();
    }

    /** Immédiat (recommandé sur l'hébergement mutualisé) ou file prioritaire "otp" si elle n'a pas de retard. */
    private function dispatch(OtpCode $otp, string $code): void
    {
        if (config('otp.delivery') !== 'queue' || config('queue.default') === 'sync' || $this->queueIsLate()) {
            $this->deliver($otp, $code);

            return;
        }

        SendOtpCode::dispatch($otp->id, $code)->onQueue(config('otp.queue'));
    }

    /** La file "otp" a-t-elle des envois en attente depuis trop longtemps (le code doit arriver en < 30 s) ? */
    private function queueIsLate(): bool
    {
        if (config('queue.default') !== 'database') {
            return false;
        }

        return rescue(fn () => DB::table(config('queue.connections.database.table', 'jobs'))
            ->where('queue', config('otp.queue'))
            ->where('available_at', '<', now()->subSeconds(config('otp.queue_max_delay_seconds'))->timestamp)
            ->exists(), false, report: false);
    }

    /** Envoi effectif : WhatsApp puis SMS si WhatsApp échoue ; journalisé sur le code (coûts). */
    public function deliver(OtpCode $otp, string $code): void
    {
        $errors = [];

        foreach ($this->senders($otp->channel) as $sender) {
            try {
                $sender->send($otp->phone, $code);

                $otp->forceFill(['sent_via' => $sender->channel() === 'log' ? $otp->channel : $sender->channel(), 'driver' => config('otp.driver'), 'sent_at' => now(), 'error' => null])->save();

                return;
            } catch (OtpDeliveryException $e) {
                $errors[] = $e->getMessage();
                Log::warning('[OTP] Échec d\'envoi '.$sender->channel().' vers '.$otp->phone.' : '.$e->getMessage());
            }
        }

        $otp->forceFill(['failed_at' => now(), 'driver' => config('otp.driver'), 'error' => mb_substr(implode(' | ', $errors), 0, 255)])->save();
    }

    /** @return list<OtpSender> dans l'ordre d'essai */
    private function senders(string $channel): array
    {
        if (config('otp.driver') === 'log') {
            return [new LogSender($channel)];
        }

        $sms = new SmsSender(config('otp.sms'));

        return $channel === 'whatsapp' && WhatsAppSender::configured()
            ? [new WhatsAppSender(config('otp.whatsapp')), $sms]
            : [$sms];
    }

    /**
     * Envois réussis (suivi des coûts) : aujourd'hui et ce mois, par canal.
     *
     * @return array{today: array<string, int>, month: array<string, int>, failed_today: int}
     */
    public static function stats(): array
    {
        $count = fn ($from) => OtpCode::query()->whereNotNull('sent_at')->where('sent_at', '>=', $from)
            ->where(fn ($q) => $q->whereNull('driver')->orWhere('driver', '!=', 'log'))
            ->selectRaw('sent_via, count(*) as total')->groupBy('sent_via')->pluck('total', 'sent_via')
            ->map(fn ($v) => (int) $v)->all();

        return [
            'today' => $count(today()),
            'month' => $count(now()->startOfMonth()),
            'failed_today' => OtpCode::query()->whereNotNull('failed_at')->where('failed_at', '>=', today())->count(),
        ];
    }
}
