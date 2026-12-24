<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailNotificationLog extends Model
{
    public const TYPE_VERIFICATION = 'verify_email';
    public const TYPE_PUBLICATION = 'service_published';
    public const TYPE_MISSING_SERVICE_IMAGES = 'missing_service_images';

    public const STATUS_WAITING = 'waiting_verification';
    public const STATUS_PENDING = 'pending';
    public const STATUS_SENDING = 'sending';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'batch_key',
        'recipient_hash',
        'missing_image_ids',
        'scheduled_at',
        'attempted_at',
        'attempts',
        'user_id',
        'notification_type',
        'period_date',
        'period_start',
        'period_end',
        'service_ids',
        'service_count',
        'status',
        'reserved_at',
        'sent_at',
        'failed_at',
        'error_message',
    ];

    protected $casts = [
        'missing_image_ids' => 'array',
        'scheduled_at' => 'datetime',
        'attempted_at' => 'datetime',
        'attempts' => 'integer',
        'period_date' => 'date',
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'service_ids' => 'array',
        'reserved_at' => 'datetime',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
