<?php

namespace App\Services;

use App\Models\DealerFeedSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DealerFeedFieldAliasCatalog
{
    public static function normalize(string $column): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($column)));
    }

    public function aliases(): array
    {
        return DB::table('dealer_feed_field_aliases')->orderBy('alias_key')->get(['alias_key', 'field'])
            ->groupBy('field')->map(fn ($rows) => $rows->pluck('alias_key')->all())->all();
    }

    public function promote(string $field, string $column): void
    {
        $key = self::normalize($column);
        if ($key === '' || strlen($key) > 191) {
            throw new DealerFeedException('Alege un câmp din feed cu un nume care poate fi folosit în catalog.');
        }

        $common = config('dealer-feeds.field_aliases', []);
        $universal = config('dealer-feeds.profiles.'.DealerFeedSource::WORDPRESS_UNIVERSAL_PROFILE.'.field_aliases', []);
        $known = [];
        foreach (array_keys(DealerFeedPreview::FIELDS) as $candidate) {
            if (in_array($key, [...($common[$candidate] ?? []), ...($universal[$candidate] ?? [])], true)) {
                $known[] = $candidate;
            }
        }
        if ($known === [$field]) {
            return;
        }
        if ($known !== []) {
            throw new DealerFeedException('Câmpul „'.$column.'” are deja altă asociere în catalogul comun.');
        }

        $aliases = DB::table('dealer_feed_field_aliases');
        $aliases->insertOrIgnore(['alias_key' => $key, 'field' => $field, 'source_column' => $column]);
        if ($aliases->where('alias_key', $key)->lockForUpdate()->value('field') !== $field) {
            throw new DealerFeedException('Câmpul „'.$column.'” are deja altă asociere în catalogul comun.');
        }
    }
}
