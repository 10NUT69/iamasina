<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class DealerUrlAlias extends Model
{
    public const BEST_AUTO_LEGACY_SLUG = 'best-auto-buzau';

    protected $fillable = ['user_id', 'slug'];

    public static function tableExists(): bool
    {
        return Schema::hasTable((new self)->getTable());
    }

    public static function isReserved(string $slug): bool
    {
        if ($slug === self::BEST_AUTO_LEGACY_SLUG) {
            return true;
        }

        return self::tableExists() && self::query()->where('slug', $slug)->exists();
    }
}
