<?php

namespace App\Services\Otp;

use App\Contracts\OtpSender;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Cloud API (Meta) : message modèle de catégorie « Authentification »
 * (corps avec le code + bouton « Copier le code »). Voir config/otp.php → whatsapp.
 */
class WhatsAppSender implements OtpSender
{
    public function __construct(private array $config) {}

    public static function configured(): bool
    {
        return filled(config('otp.whatsapp.token')) && filled(config('otp.whatsapp.phone_number_id'));
    }

    public function send(string $phone, string $code): void
    {
        $c = $this->config;

        if (blank($c['token'] ?? null) || blank($c['phone_number_id'] ?? null)) {
            throw new OtpDeliveryException('WhatsApp non configuré (OTP_WHATSAPP_TOKEN, OTP_WHATSAPP_PHONE_NUMBER_ID).');
        }

        $url = 'https://graph.facebook.com/'.($c['api_version'] ?? 'v21.0').'/'.$c['phone_number_id'].'/messages';

        try {
            $response = Http::timeout((int) ($c['timeout'] ?? 10))->withToken($c['token'])->acceptJson()->post($url, [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => ltrim($phone, '+'),
                'type' => 'template',
                'template' => [
                    'name' => $c['template'],
                    'language' => ['code' => $c['language'] ?? 'fr'],
                    'components' => [
                        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                        // Bouton « Copier le code » des modèles d'authentification
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
                    ],
                ],
            ]);
        } catch (\Throwable $e) {
            throw new OtpDeliveryException('WhatsApp : '.$e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            throw new OtpDeliveryException('WhatsApp : '.($response->json('error.message') ?? 'réponse '.$response->status()));
        }
    }

    public function channel(): string
    {
        return 'whatsapp';
    }
}
