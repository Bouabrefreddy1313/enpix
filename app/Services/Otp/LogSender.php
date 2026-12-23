<?php

namespace App\Services\Otp;

use App\Contracts\OtpSender;
use Illuminate\Support\Facades\Log;

/** Développement : le code est écrit dans storage/logs/laravel.log, rien n'est envoyé. */
class LogSender implements OtpSender
{
    public function __construct(private string $as = 'sms') {}

    public function send(string $phone, string $code): void
    {
        Log::info("[OTP] Code pour {$phone} ({$this->as}) : {$code}");
    }

    public function channel(): string
    {
        return 'log';
    }
}
