<?php

namespace App\Support;

use Illuminate\Support\Str;

final class DealerLocation
{
    public static function withoutPlaceNames(string $name, ?string $locality, ?string $county): string
    {
        $places = array_unique(array_filter([
            Str::slug(self::localityName($locality, $county)),
            Str::slug((string) $county),
        ]));
        if ($places === []) {
            return $name;
        }

        // Match complete words and prefer a multi-word locality over an overlapping county name.
        usort($places, fn (string $first, string $second) => strlen($second) <=> strlen($first));
        $variants = [
            'a' => '[aăâ]', 'i' => '[iî]', 's' => '[sșş]', 't' => '[tțţ]',
            '-' => '[^\p{L}\p{N}]+',
        ];
        $pattern = implode('|', array_map(fn (string $place) => strtr($place, $variants), $places));
        $parts = preg_split('/(?<![\p{L}\p{N}])(?:' . $pattern . ')(?![\p{L}\p{N}])/iu', $name);

        if (count($parts) === 1) {
            return $name;
        }

        return implode(' ', array_filter(array_map(
            fn (string $part) => preg_replace('/^[\s,;:.\/|()\[\]\-–—]+|[\s,;:.\/|()\[\]\-–—]+$/u', '', $part),
            $parts,
        ), fn (string $part) => $part !== ''));
    }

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

    public static function streetAddress(?string $address, ?string $locality, ?string $county): string
    {
        $parts = explode(',', (string) $address);
        while ($parts && (self::sameName(end($parts), $locality) || self::sameName(end($parts), $county))) {
            array_pop($parts);
        }

        return trim(implode(',', $parts));
    }

    public static function addressLabel(?string $address, ?string $locality, ?string $county): string
    {
        return implode(', ', array_filter([
            self::streetAddress($address, $locality, $county),
            self::label($locality, $county),
        ]));
    }
}
