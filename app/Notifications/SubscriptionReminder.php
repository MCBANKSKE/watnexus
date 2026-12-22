<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\CompanySubscription;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Your plan ends soon" / "Your plan has ended" email with Paybill details.
 */
class SubscriptionReminder extends Notification
{
    public function __construct(
        public Company $company,
        public CompanySubscription $subscription,
        public string $kind, // ending | ended
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $plan = $this->subscription->plan;
        $isTrial = $plan?->isTrial();
        $what = $isTrial ? 'free trial' : ($plan?->display_name ?? 'WatNexus').' plan';
        $ends = ($isTrial ? ($this->subscription->trial_ends_at ?? $this->subscription->ends_at) : $this->subscription->ends_at)?->format('l, j M Y');

        $mail = (new MailMessage)
            ->subject($this->kind === 'ending'
                ? "Your WatNexus {$what} ends on {$ends}"
                : "Your WatNexus {$what} has ended")
            ->greeting($this->kind === 'ending' ? "Your {$what} ends soon" : "Your {$what} has ended")
            ->line($this->kind === 'ending'
                ? 'Hi '.trim(strtok((string) ($notifiable->name ?? ''), ' ') ?: 'there').", the {$what} for **{$this->company->name}** ends on **{$ends}**. Renew now and your team keeps sending messages without a break."
                : 'Hi '.trim(strtok((string) ($notifiable->name ?? ''), ' ') ?: 'there').", the {$what} for **{$this->company->name}** has ended, so WatNexus has paused sending messages for you. Incoming messages still arrive, and your contacts, chats and templates are safe.")
            ->action($this->kind === 'ending' ? 'Renew with M-Pesa' : 'Pay and resume sending', url('/admin/billing'));

        if ($paybill = config('services.mpesa.shortcode')) {
            $mail->line("**Prefer the M-Pesa menu?** Lipa na M-Pesa → Pay Bill → Business number **{$paybill}** → Account number **{$this->company->billing_account}**. Payments are matched to your account automatically.");
        }

        return $mail;
    }
}
