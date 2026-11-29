<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class DealerWorkLocation extends Model
{
    public const PRIMARY_POSITION = 0;

    public const SECONDARY_POSITION = 1;

    public static function tableExists(): bool
    {
        return Schema::hasTable((new self)->getTable());
    }

    public function locality(): BelongsTo
    {
        return $this->belongsTo(Locality::class);
    }
}
