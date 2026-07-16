<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;

/**
 * @property int $id
 * @property int $feed_id
 * @property FeedStatus $status
 * @property \Illuminate\Support\Carbon $created_at
 */
final class EbayFeedStateHistory extends Model
{
    protected $table = 'ebay_feed_state_history';

    public $timestamps = false;

    protected $fillable = [
        'feed_id',
        'status',
    ];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'status'     => FeedStatus::class,
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<EbayFeed, $this> */
    public function feed(): BelongsTo
    {
        return $this->belongsTo(EbayFeed::class, 'feed_id');
    }
}
