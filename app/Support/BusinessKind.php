<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The kinds of business in config/gokatale.php (restaurant, bar, pharmacy, hardware...). Every shop kind is
 * stored as gk_business_type "retail", which the back office and the till apps check; the exact kind is in
 * gk_business_kind.
 */
class BusinessKind
{
    public static function all(): array
    {
        return config('gokatale.business_types');
    }

    public static function exists(?string $kind): bool
    {
        return $kind !== null && isset(self::all()[$kind]);
    }

    public static function isRetail(?string $kind): bool
    {
        return ! empty(self::all()[$kind ?? '']['retail']);
    }

    /** What goes in gk_business_type. */
    public static function type(string $kind): string
    {
        return self::isRetail($kind) ? 'retail' : $kind;
    }

    /** The company's exact kind; businesses from before kinds were kept fall back to their type. */
    public static function of(object $company): string
    {
        $kind = $company->gk_business_kind ?? null;

        return self::exists($kind) && self::type($kind) === ($company->gk_business_type ?? '') ? $kind
            : (self::exists($company->gk_business_type ?? null) ? $company->gk_business_type : 'restaurant');
    }

    public static function label(?string $kind): string
    {
        return self::all()[$kind ?? '']['label'] ?? 'Business';
    }

    /** For pick lists: ['Food and drinks' => [key => label], 'Shops' => [...]]. */
    public static function groups(): array
    {
        $out = ['Food and drinks' => [], 'Shops' => []];
        foreach (self::all() as $key => $t) {
            $out[empty($t['retail']) ? 'Food and drinks' : 'Shops'][$key] = $t['label'];
        }

        return $out;
    }

    /** Guesses the kind from words in the business name; null when nothing matches. */
    public static function guess(string $name): ?string
    {
        $name = Str::lower($name);
        foreach (self::all() as $key => $t) {
            foreach ($t['keywords'] as $word) {
                // Short words must stand alone, so "Barbara", "Team" and "Innovation" are not a bar, a café or an inn.
                $end = mb_strlen($word) <= 4 ? 's?\b' : '';
                if (preg_match('/\b'.preg_quote($word, '/').$end.'/u', $name)) {
                    return $key;
                }
            }
        }

        return null;
    }
}
