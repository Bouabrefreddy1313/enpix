<?php

namespace App\Contracts;

/**
 * Envoi d'un code à usage unique. Implémentations : App\Services\Otp\{LogSender, SmsSender, WhatsAppSender}.
 * Doit lever App\Services\Otp\OtpDeliveryException en cas d'échec (bascule WhatsApp → SMS).
 */
interface OtpSender
{
    /**
     * @param  string  $phone  numéro au format E.164 (+2250708123456)
     * @param  string  $code  code en clair (6 chiffres) — jamais journalisé hors du driver "log"
     */
    public function send(string $phone, string $code): void;

    /** Nom court du canal réellement utilisé : log | sms | whatsapp. */
    public function channel(): string;
}
