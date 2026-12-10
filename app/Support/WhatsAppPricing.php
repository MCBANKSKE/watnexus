<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\MessageTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Meta's per-message prices (config/whatsapp_pricing.php) and estimates
 * of what a send will cost the business. Meta bills the business directly;
 * these are estimates only.
 */
class WhatsAppPricing
{
    /** @return array<string, array<string, mixed>> */
    public static function markets(): array
    {
        return config('whatsapp_pricing.markets', []);
    }

    public static function marketForCountry(?string $iso2): ?string
    {
        if (! $iso2) {
            return null;
        }

        foreach (static::markets() as $key => $market) {
            if (in_array(strtoupper($iso2), $market['countries'] ?? [], true)) {
                return $key;
            }
        }

        return null;
    }

    public static function marketForPhone(?string $phone): ?string
    {
        return static::marketForCountry(Countries::detect($phone)['iso2'] ?? null);
    }

    public static function rate(string $market, string $category): ?float
    {
        $rate = static::markets()[$market]['rates'][strtolower($category)] ?? null;

        return $rate === null ? null : (float) $rate;
    }

    /**
     * Estimate the Meta cost of sending one template message to each phone.
     *
     * @param  iterable<string>  $phones
     * @return array{category: string, messages: int, priced: int, unpriced: int, usd: float, markets: array<string, int>}
     */
    public static function estimate(iterable $phones, string $category): array
    {
        $category = strtolower($category);
        $result = ['category' => $category, 'messages' => 0, 'priced' => 0, 'unpriced' => 0, 'usd' => 0.0, 'markets' => []];
        $cache = [];

        foreach ($phones as $phone) {
            $result['messages']++;
            $prefix = substr(preg_replace('/\D+/', '', (string) $phone), 0, 4);
            $market = $cache[$prefix] ??= (static::marketForPhone($phone) ?? false);
            $rate = $market ? static::rate($market, $category) : null;

            if ($rate === null) {
                $result['unpriced']++;

                continue;
            }

            $result['priced']++;
            $result['usd'] += $rate;
            $result['markets'][$market] = ($result['markets'][$market] ?? 0) + 1;
        }

        $result['usd'] = round($result['usd'], 4);

        return $result;
    }

    /**
     * Estimate for a campaign audience: unique, active contacts from the
     * given lists and individual contacts.
     *
     * @param  array<int|string>  $listIds
     * @param  array<int|string>  $contactIds
     */
    public static function estimateAudience(?MessageTemplate $template, array $listIds, array $contactIds): ?array
    {
        if (! $template) {
            return null;
        }

        $fromLists = $listIds
            ? DB::table('contact_list_contact')->whereIn('contact_list_id', $listIds)->pluck('contact_id')
            : collect();

        $ids = $fromLists->merge($contactIds)->map(fn ($id) => (int) $id)->unique()->values();

        $phones = $ids->isEmpty()
            ? collect()
            : Contact::query()->whereIn('id', $ids)->where('status', 'active')->pluck('phone');

        return static::estimate($phones, (string) $template->category);
    }

    public static function usd(float $amount): string
    {
        return '$'.number_format($amount, $amount < 1 && $amount > 0 ? 4 : 2);
    }

    /** "≈ KES 3,240" for display next to USD amounts. */
    public static function local(float $usd, string $currency = 'KES'): ?string
    {
        $rate = config("whatsapp_pricing.display_rates.{$currency}");

        return $rate ? '≈ '.$currency.' '.number_format($usd * $rate, $usd * $rate < 10 ? 2 : 0) : null;
    }

    /** One-line summary for UIs, or null when nothing to estimate. */
    public static function summary(?array $estimate): ?string
    {
        if (! $estimate || $estimate['messages'] === 0) {
            return null;
        }

        $label = config('whatsapp_pricing.categories.'.$estimate['category'].'.label', ucfirst($estimate['category']));
        $text = number_format($estimate['messages']).' '.strtolower($label).' '.($estimate['messages'] === 1 ? 'message' : 'messages');

        if ($estimate['priced'] > 0) {
            $text .= ' ≈ '.static::usd($estimate['usd']).' ('.ltrim((string) static::local($estimate['usd']), '≈ ').') billed by Meta to your WhatsApp account';
        }

        if ($estimate['unpriced'] > 0) {
            $text .= '. '.number_format($estimate['unpriced']).' '.($estimate['unpriced'] === 1 ? 'recipient is' : 'recipients are').' in countries not in our price list; see Meta\'s rate card';
        }

        return $text.'.';
    }
}
