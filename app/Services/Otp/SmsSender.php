<?php

namespace App\Services\Otp;

use App\Contracts\OtpSender;
use Illuminate\Support\Facades\Http;

/**
 * Fournisseur SMS générique par HTTP (config/otp.php → sms) : URL, clé, expéditeur et noms des champs
 * configurables dans le .env, pour s'adapter à la plupart des agrégateurs (Côte d'Ivoire ou international).
 */
class SmsSender implements OtpSender
{
    public function __construct(private array $config) {}

    public static function configured(): bool
    {
        return filled(config('otp.sms.url'));
    }

    public function send(string $phone, string $code): void
    {
        $c = $this->config;

        if (blank($c['url'] ?? null)) {
            throw new OtpDeliveryException('Fournisseur SMS non configuré (OTP_SMS_URL).');
        }

        $payload = [
            $c['to_field'] => $this->formatNumber($phone, $c['number_format'] ?? 'e164'),
            $c['message_field'] => OtpMessage::text($code),
            $c['sender_field'] => $c['sender'],
        ];

        $request = Http::timeout((int) ($c['timeout'] ?? 10))->acceptJson();

        if (filled($c['api_key'] ?? null)) {
            $request = $request->withHeaders([$c['auth_header'] ?: 'Authorization' => ($c['auth_prefix'] ?? '').$c['api_key']]);
        }

        try {
            $response = match (true) {
                strtoupper($c['method'] ?? 'POST') === 'GET' || ($c['format'] ?? 'json') === 'query' => $request->get($c['url'], $payload),
                ($c['format'] ?? 'json') === 'form' => $request->asForm()->post($c['url'], $payload),
                default => $request->asJson()->post($c['url'], $payload),
            };
        } catch (\Throwable $e) {
            throw new OtpDeliveryException('SMS : '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new OtpDeliveryException('SMS : réponse '.$response->status().' '.mb_substr((string) $response->body(), 0, 150));
        }
    }

    public function channel(): string
    {
        return 'sms';
    }

    private function formatNumber(string $e164, string $format): string
    {
        $digits = ltrim($e164, '+');

        return match ($format) {
            'international' => $digits,
            'national' => substr($digits, 3),
            default => $e164,
        };
    }
}
