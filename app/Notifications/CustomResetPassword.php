<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class CustomResetPassword extends ResetPassword
{
    /**
     * Build the branded password reset mail.
     */
    public function toMail($notifiable): MailMessage
    {
        $expire = config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60);

        return (new MailMessage)
            ->subject('Reset your WatNexus password')
            ->greeting('Reset your password')
            ->line('We received a request to reset the password for the WatNexus account '.($notifiable->email ? '**'.$notifiable->email.'**' : '').'. Choose a new one with the button below.')
            ->action('Choose a new password', $this->resetUrl($notifiable))
            ->line('The link works for '.$expire.' minutes. If you didn\'t ask for this, ignore this email: your password stays the same.');
    }

    /**
     * Build the reset URL (frontend takes over from here).
     */
    protected function resetUrl($notifiable): string
    {
        if (static::$createUrlCallback) {
            return call_user_func(static::$createUrlCallback, $notifiable, $this->token);
        }

        return url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));
    }
}
