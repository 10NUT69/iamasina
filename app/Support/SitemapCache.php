<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

final class SitemapCache
{
    public static function key(string $date): string
    {
        return 'sitemap.xml:v7:' . $date;
    }

    public static function forgetRecent(): void
    {
        $today = now();
        foreach ([$today->toDateString(), $today->copy()->subDay()->toDateString()] as $date) {
            $key = self::key($date);
            Cache::forget($key);
            Cache::forget($key . ':generated_at');
        }
    }
}
