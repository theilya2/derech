<?php

namespace App\Services\Otp;

use App\Mail\OtpCodeMail;
use App\Models\OtpCode;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Hash;

class OtpService
{
    public function __construct(private OtpSender $sender) {}

    /** Send a code to a normalized phone number, or to an email address. */
    public function issue(string $to): void
    {
        OtpCode::where('destination', $to)->whereNull('used_at')->delete();

        $length = (int) config('rides.otp.length');
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        OtpCode::create([
            'destination' => $to,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addSeconds((int) config('rides.otp.ttl_s')),
        ]);

        if (str_contains($to, '@')) {
            // Codes also go to the log while email delivery is being set up.
            logger()->info("OTP for {$to}: {$code}");
            try {
                Mail::to($to)->send(new OtpCodeMail($code));
            } catch (\Throwable $e) {
                report($e);
                throw ValidationException::withMessages(['email' => __('rides.otp_mail_failed')]);
            }
        } else {
            $this->sender->send($to, $code);
        }
    }

    public function verify(string $to, string $code): bool
    {
        $otp = OtpCode::where('destination', $to)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if (! $otp || $otp->attempts >= (int) config('rides.otp.max_attempts')) {
            return false;
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            return false;
        }

        $otp->forceFill(['used_at' => now()])->save();

        return true;
    }
}
