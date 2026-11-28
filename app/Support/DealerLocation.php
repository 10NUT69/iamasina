<?php

namespace App\Support;

use Illuminate\Support\Str;

final class DealerLocation
{
    public static function sameName(?string $locality, ?string $county): bool
    {
        $localityKey = Str::slug((string) $locality);

        return $localityKey !== '' && $localityKey === Str::slug((string) $county);
    }

    public static function localityName(?string $locality, ?string $county): string
    {
        $locality = Str::squish((string) $locality);
        $parts = explode(',', $locality);

        if (count($parts) > 1 && self::sameName(end($parts), $county)) {
            array_pop($parts);
            $locality = trim(implode(',', $parts));
        }

        return $locality;
    }

    public static function label(?string $locality, ?string $county): string
    {
        $locality = self::localityName($locality, $county);
        $county = Str::squish((string) $county);
        if (self::sameName($locality, $county)) {
            return $locality;
        }

        return implode(', ', array_filter([$locality, $county]));
    }

    public static function addressLabel(?string $address, ?string $locality, ?string $county): string
    {
        $parts = explode(',', (string) $address);
        while ($parts && (self::sameName(end($parts), $locality) || self::sameName(end($parts), $county))) {
            array_pop($parts);
        }

        return implode(', ', array_filter([trim(implode(',', $parts)), self::label($locality, $county)]));
    }
}
