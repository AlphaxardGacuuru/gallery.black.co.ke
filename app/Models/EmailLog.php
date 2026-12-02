<?php

namespace App\Models;

use App\Enums\EmailNotificationCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One email the app sent, logged when Mailgun accepts it and updated from
 * Mailgun's webhooks as it's delivered, delayed, failed or reported as
 * spam. Kept for RETENTION_DAYS.
 */
class EmailLog extends Model
{
    use HasFactory, HasUuids, Prunable;

    public const RETENTION_DAYS = 90;

    /** Accepted by Mailgun, nothing heard back yet. */
    public const STATUS_SENT = 'sent';

    /** A temporary failure. Mailgun keeps retrying. */
    public const STATUS_DELAYED = 'delayed';

    public const STATUS_DELIVERED = 'delivered';

    /** Mailgun gave up on it. */
    public const STATUS_FAILED = 'failed';

    /** Delivered, then reported as spam by the recipient. */
    public const STATUS_COMPLAINED = 'complained';

    public const STATUSES = [
        self::STATUS_SENT,
        self::STATUS_DELAYED,
        self::STATUS_DELIVERED,
        self::STATUS_FAILED,
        self::STATUS_COMPLAINED,
    ];

    /**
     * The address doesn't exist or Mailgun has it on its bounce list. The
     * user stops getting email until they change their address.
     */
    public const FAILURE_BAD_ADDRESS = 'bad_address';

    /** The inbox is full (4.2.2). Counts toward MAILBOX_FULL_STRIKES. */
    public const FAILURE_MAILBOX_FULL = 'mailbox_full';

    /**
     * The receiving server refused us, not the address (e.g. Gmail's
     * 4.7.28 rate limit). Our domain's problem, so the user is left alone.
     */
    public const FAILURE_SENDER_BLOCKED = 'sender_blocked';

    /**
     * Mailgun didn't try because the address reported us as spam before.
     */
    public const FAILURE_SUPPRESSED = 'suppressed';

    /** Any other temporary failure. Mailgun retries it. */
    public const FAILURE_TEMPORARY = 'temporary';

    public const FAILURE_OTHER = 'other';

    public const FAILURE_CATEGORIES = [
        self::FAILURE_BAD_ADDRESS,
        self::FAILURE_MAILBOX_FULL,
        self::FAILURE_SENDER_BLOCKED,
        self::FAILURE_SUPPRESSED,
        self::FAILURE_TEMPORARY,
        self::FAILURE_OTHER,
    ];

    /**
     * Full-inbox failures on this many different emails, spread over at
     * least MAILBOX_FULL_SPAN_DAYS within MAILBOX_FULL_WINDOW_DAYS, mark the
     * address as abandoned.
     */
    public const MAILBOX_FULL_STRIKES = 3;

    public const MAILBOX_FULL_SPAN_DAYS = 7;

    public const MAILBOX_FULL_WINDOW_DAYS = 30;

    protected $fillable = [
        'user_id',
        'recipient',
        'subject',
        'notification_type',
        'category',
        'message_id',
        'status',
        'failure_category',
        'failure_code',
        'failure_message',
        'delivered_at',
        'failed_at',
        'complained_at',
    ];

    protected $casts = [
        'category' => EmailNotificationCategory::class,
        'delivered_at' => 'datetime',
        'failed_at' => 'datetime',
        'complained_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Webhooks can arrive out of order (a retry's "delayed" after the
     * "delivered"), so a status only moves to a later one.
     */
    public function canMoveTo(string $status): bool
    {
        return array_search($status, self::STATUSES, true) > array_search($this->status, self::STATUSES, true);
    }

    public function prunable(): Builder
    {
        return static::query()
            ->where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
