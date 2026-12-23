<?php

namespace App\Jobs;

use App\Models\OtpCode;
use App\Services\Otp\OtpService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Envoi d'un code OTP par la file prioritaire "otp" (contenu chiffré : le code n'est jamais lisible en base). */
class SendOtpCode implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $otpId, public string $code) {}

    public function handle(OtpService $otp): void
    {
        $record = OtpCode::query()->find($this->otpId);

        if ($record && ! $record->used_at && ! $record->isExpired() && ! $record->sent_at) {
            $otp->deliver($record, $this->code);
        }
    }
}
