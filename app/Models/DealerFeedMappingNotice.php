<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealerFeedMappingNotice extends Model
{
    public const MAPPED = 'mapped';
    public const FALLBACK = 'fallback';
    public const UNKNOWN_BRAND = 'unknown_brand';
    public const MISSING_OTHER_MODEL = 'missing_other_model';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(DealerFeedSource::class);
    }
}
