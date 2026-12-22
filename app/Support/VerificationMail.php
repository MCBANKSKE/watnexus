<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the email-verification link without letting a mail-server problem
 * break signup: a failure is logged and reported back as a status the
 * verification page explains, instead of a 500 error.
 */
class VerificationMail
{
    public const SENT = 'verification-link-sent';

    public const FAILED = 'verification-link-failed';

    public static function send(User $user): string
    {
        try {
            $user->sendEmailVerificationNotification();

            return self::SENT;
        } catch (Throwable $e) {
            Log::error('Verification email could not be sent', ['user' => $user->id, 'mailer' => config('mail.default'), 'error' => $e->getMessage()]);
            report($e);

            return self::FAILED;
        }
    }
}
