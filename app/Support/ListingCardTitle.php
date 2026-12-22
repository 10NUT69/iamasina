<?php

namespace App\Support;

use Illuminate\Support\Str;

final class ListingCardTitle
{
    public static function format(string $title): string
    {
        // Keep single separators already surrounded by spaces.
        $clean = preg_replace('~(?<=\S)[/\\\\|]|[/\\\\|](?=\S)|\*{2,}~u', ' ', $title);
        $clean = Str::squish($clean ?? $title);

        return $clean === '' ? $title : $clean;
    }
}
