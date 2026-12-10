<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Message;

/**
 * Whether the current company has set up Meta billing for its WhatsApp
 * account. Meta has no simple API for this, so we combine the company's
 * own confirmation with what we observe: delivered templates mean billing
 * works, and error 131042 means it doesn't.
 */
class MetaBilling
{
    /** Meta error for "Business eligibility payment issue". */
    public const PAYMENT_ERROR_CODES = ['131042'];

    public static function company(): ?Company
    {
        return app(CompanyContext::class)->get();
    }

    public static function paymentMethodLikelyAdded(): bool
    {
        if (static::recentPaymentFailures() > 0) {
            return false;
        }

        if (data_get(static::company()?->settings, 'meta_payment_method_confirmed_at')) {
            return true;
        }

        return Message::query()
            ->where('direction', 'outbound')
            ->where('type', 'template')
            ->whereIn('status', ['delivered', 'read'])
            ->exists();
    }

    public static function confirmPaymentMethod(): void
    {
        $company = static::company();

        if (! $company) {
            return;
        }

        $company->forceFill(['settings' => array_merge($company->settings ?? [], [
            'meta_payment_method_confirmed_at' => now()->toIso8601String(),
        ])])->save();
    }

    /** Messages that failed with a Meta payment error in the last 7 days. */
    public static function recentPaymentFailures(int $days = 7): int
    {
        $since = now()->subDays($days);
        $confirmed = data_get(static::company()?->settings, 'meta_payment_method_confirmed_at');

        // Failures from before the company said it fixed billing no longer count.
        if ($confirmed && ($confirmedAt = \Illuminate\Support\Carbon::parse($confirmed))->greaterThan($since)) {
            $since = $confirmedAt;
        }

        return Message::query()
            ->where('direction', 'outbound')
            ->where('status', 'failed')
            ->whereIn('error_code', self::PAYMENT_ERROR_CODES)
            ->where('updated_at', '>=', $since)
            ->count();
    }

    /**
     * Persistent dashboard notification shown right after WhatsApp is
     * connected, pointing the company to Meta billing.
     */
    public static function notifyNextStep(): void
    {
        if (static::paymentMethodLikelyAdded()) {
            return;
        }

        \Filament\Notifications\Notification::make()
            ->title('Next: add a payment method in Meta')
            ->body('Meta bills your WhatsApp account directly for campaigns, OTPs and alerts. Add a card now so your first campaign doesn\'t fail. Replies within 24 hours are free.')
            ->icon('heroicon-o-credit-card')
            ->warning()
            ->persistent()
            ->actions([
                \Filament\Actions\Action::make('billing')->label('Open Meta billing')->url(config('whatsapp_pricing.billing_url'), shouldOpenInNewTab: true)->button(),
                \Filament\Actions\Action::make('guide')->label('How it works')->url(route('docs.show', 'whatsapp-costs'), shouldOpenInNewTab: true)->link(),
            ])
            ->send();
    }
}
