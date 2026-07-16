<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;
use Zislogic\Ebay\Api\Feed\Enums\FeedType;
use Zislogic\Ebay\Api\Feed\Exceptions\EbayFeedException;

/**
 * @property int $id
 * @property int $credential_id
 * @property FeedType $feed_type
 * @property FeedStatus $status
 * @property string|null $marketplace_id
 * @property string|null $task_number
 * @property string|null $request_feed
 * @property bool $uploaded
 * @property string|null $response_feed
 * @property bool $processed
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, EbayFeedStateHistory> $stateHistory
 *
 * @method static Builder<static> forCredential(int $credentialId)
 * @method static Builder<static> pending()
 * @method static Builder<static> awaitingUpload()
 * @method static Builder<static> awaitingDownload()
 * @method static Builder<static> ofType(FeedType $type)
 * @method static Builder<static> uploadTypes()
 */
final class EbayFeed extends Model
{
    protected $table = 'ebay_feeds';

    protected $fillable = [
        'credential_id',
        'feed_type',
        'status',
        'marketplace_id',
        'task_number',
        'request_feed',
        'uploaded',
        'response_feed',
        'processed',
    ];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'feed_type' => FeedType::class,
            'status'    => FeedStatus::class,
            'uploaded'  => 'boolean',
            'processed' => 'boolean',
        ];
    }

    /** @return HasMany<EbayFeedStateHistory, $this> */
    public function stateHistory(): HasMany
    {
        return $this->hasMany(EbayFeedStateHistory::class, 'feed_id');
    }

    /**
     * The task number is only populated once eBay has accepted the task, so it is
     * nullable in the schema. Callers that act on an eBay task need it guaranteed.
     */
    public function requireTaskNumber(): string
    {
        return $this->task_number ?? throw EbayFeedException::taskNumberMissing($this->id);
    }

    public function transitionTo(FeedStatus $status): void
    {
        $this->status = $status;
        $this->save();

        $this->stateHistory()->create(['status' => $status]);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForCredential(Builder $query, int $credentialId): Builder
    {
        return $query->where('credential_id', $credentialId);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', [
            FeedStatus::Queued->value,
            FeedStatus::TaskCreated->value,
            FeedStatus::InProcess->value,
        ]);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeAwaitingUpload(Builder $query): Builder
    {
        return $query->where('status', FeedStatus::TaskCreated->value)
            ->where('uploaded', false)
            ->whereNotNull('task_number')
            ->whereNotNull('request_feed');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeAwaitingDownload(Builder $query): Builder
    {
        return $query->where('status', FeedStatus::Completed->value)
            ->whereNotNull('task_number')
            ->whereNull('response_feed');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOfType(Builder $query, FeedType $type): Builder
    {
        return $query->where('feed_type', $type->value);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeUploadTypes(Builder $query): Builder
    {
        return $query->whereIn('feed_type', array_map(
            fn (FeedType $t): string => $t->value,
            FeedType::uploadTypes(),
        ));
    }
}
