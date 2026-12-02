<?php

namespace App\Support;

use App\Models\Country;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Country dialling codes for phone pickers and for showing which country
 * a WhatsApp number belongs to.
 */
class Countries
{
    /**
     * When several countries share a code, the one shown for a number.
     *
     * @var array<string, string>
     */
    protected const PREFERRED = ['1' => 'US', '7' => 'RU', '44' => 'GB', '61' => 'AU', '590' => 'GP', '262' => 'RE', '47' => 'NO', '358' => 'FI', '212' => 'MA', '599' => 'CW'];

    /**
     * @return Collection<int, array{iso2: string, name: string, emoji: string, code: string}>
     */
    public static function all(): Collection
    {
        try {
            return Cache::remember('countries:dial-codes:v1', now()->addDay(), function () {
                if (! Schema::hasTable('countries')) {
                    return collect();
                }

                return Country::query()
                    ->orderBy('name')
                    ->get(['iso2', 'name', 'emoji', 'phonecode'])
                    ->map(fn (Country $c) => [
                        'iso2' => strtoupper((string) $c->iso2),
                        'name' => (string) $c->name,
                        'emoji' => (string) ($c->emoji ?? ''),
                        // "+1-684" -> "1684"; "+1-809 and 1-829" -> "1809"
                        'code' => preg_match('/\d[\d-]*/', (string) $c->phonecode, $m) ? str_replace('-', '', $m[0]) : '',
                    ])
                    ->filter(fn ($c) => $c['code'] !== '' && $c['iso2'] !== '')
                    ->values();
            });
        } catch (Throwable) {
            return collect();
        }
    }

    /**
     * Options for a select: ['KE' => '🇰🇪 Kenya (+254)', ...].
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return static::all()
            ->mapWithKeys(fn ($c) => [$c['iso2'] => trim("{$c['emoji']} {$c['name']} (+{$c['code']})")])
            ->all();
    }

    public static function codeFor(?string $iso2): ?string
    {
        return static::all()->firstWhere('iso2', strtoupper((string) $iso2))['code'] ?? null;
    }

    /**
     * Country of an international number (longest matching code wins).
     *
     * @return array{iso2: string, name: string, emoji: string, code: string}|null
     */
    public static function detect(?string $phone): ?array
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === '') {
            return null;
        }

        $matches = static::all()
            ->filter(fn ($c) => str_starts_with($digits, $c['code']))
            ->sortByDesc(fn ($c) => strlen($c['code']));

        if ($matches->isEmpty()) {
            return null;
        }

        $longest = strlen($matches->first()['code']);
        $candidates = $matches->filter(fn ($c) => strlen($c['code']) === $longest);
        $preferred = self::PREFERRED[$candidates->first()['code']] ?? null;

        return ($preferred ? $candidates->firstWhere('iso2', $preferred) : null) ?? $candidates->first();
    }
}
