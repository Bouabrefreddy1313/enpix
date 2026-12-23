<?php

namespace App\Services\Otp;

final class OtpMessage
{
    public static function text(string $code): string
    {
        return strtr((string) config('otp.message'), [':code' => $code, ':minutes' => (string) intdiv((int) config('otp.ttl_seconds'), 60)]);
    }
}
