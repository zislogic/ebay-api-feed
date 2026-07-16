<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;
use Zislogic\Ebay\Api\Feed\Enums\FeedType;
use Zislogic\Ebay\Api\Feed\Exceptions\EbayFeedException;
use Zislogic\Ebay\Api\Feed\Models\EbayFeed;
use Zislogic\Ebay\Api\Feed\Tests\TestCase;

final class EbayFeedModelTest extends TestCase
{
    /** @param array<string, mixed> $attributes */
    private function createFeed(array $attributes = []): EbayFeed
    {
        return EbayFeed::create(array_merge([
            'credential_id' => 1,
            'feed_type'     => FeedType::LmsReviseFixedPriceItem,
            'status'        => FeedStatus::Queued,
            'marketplace_id' => 'EBAY_DE',
        ], $attributes));
    }

    #[Test]
    public function it_casts_enum_columns(): void
    {
        $feed = $this->createFeed()->fresh();

        $this->assertSame(FeedType::LmsReviseFixedPriceItem, $feed->feed_type);
        $this->assertSame(FeedStatus::Queued, $feed->status);
        $this->assertFalse($feed->uploaded);
        $this->assertFalse($feed->processed);
    }

    #[Test]
    public function transition_to_persists_status_and_records_history(): void
    {
        $feed = $this->createFeed();

        $feed->transitionTo(FeedStatus::TaskCreated);
        $feed->transitionTo(FeedStatus::InProcess);

        $this->assertSame(FeedStatus::InProcess, $feed->fresh()->status);
        $this->assertDatabaseHas('ebay_feeds', [
            'id'     => $feed->id,
            'status' => FeedStatus::InProcess->value,
        ]);

        $history = $feed->stateHistory()->orderBy('id')->get();

        $this->assertCount(2, $history);
        $this->assertSame(FeedStatus::TaskCreated, $history[0]->status);
        $this->assertSame(FeedStatus::InProcess, $history[1]->status);
    }

    #[Test]
    public function require_task_number_throws_when_task_has_not_been_created(): void
    {
        $feed = $this->createFeed();

        $this->expectException(EbayFeedException::class);
        $this->expectExceptionMessage("Feed #{$feed->id} has no eBay task number yet");

        $feed->requireTaskNumber();
    }

    #[Test]
    public function require_task_number_returns_the_task_number(): void
    {
        $feed = $this->createFeed(['task_number' => 'task-123']);

        $this->assertSame('task-123', $feed->requireTaskNumber());
    }

    #[Test]
    public function awaiting_upload_scope_only_matches_created_unuploaded_feeds_with_a_file(): void
    {
        $match = $this->createFeed([
            'status'       => FeedStatus::TaskCreated,
            'task_number'  => 'task-1',
            'request_feed' => 'revise.xml',
        ]);

        $this->createFeed(['status' => FeedStatus::Queued, 'request_feed' => 'revise.xml']);
        $this->createFeed([
            'status'       => FeedStatus::TaskCreated,
            'task_number'  => 'task-2',
            'request_feed' => 'revise.xml',
            'uploaded'     => true,
        ]);
        $this->createFeed(['status' => FeedStatus::TaskCreated, 'task_number' => 'task-3']);
        $this->createFeed(['status' => FeedStatus::TaskCreated, 'request_feed' => 'revise.xml']);

        $feeds = EbayFeed::awaitingUpload()->get();

        $this->assertCount(1, $feeds);
        $this->assertSame($match->id, $feeds->first()?->id);
    }

    #[Test]
    public function awaiting_download_scope_only_matches_completed_feeds_without_a_result(): void
    {
        $match = $this->createFeed(['status' => FeedStatus::Completed, 'task_number' => 'task-1']);

        $this->createFeed([
            'status'        => FeedStatus::Completed,
            'task_number'   => 'task-2',
            'response_feed' => 'result.xml',
        ]);
        $this->createFeed(['status' => FeedStatus::Completed]);
        $this->createFeed(['status' => FeedStatus::InProcess, 'task_number' => 'task-3']);

        $feeds = EbayFeed::awaitingDownload()->get();

        $this->assertCount(1, $feeds);
        $this->assertSame($match->id, $feeds->first()?->id);
    }

    #[Test]
    public function pending_scope_matches_non_terminal_statuses(): void
    {
        foreach (FeedStatus::cases() as $status) {
            $this->createFeed(['status' => $status]);
        }

        $statuses = EbayFeed::pending()->get()->map(fn (EbayFeed $f): FeedStatus => $f->status);

        $this->assertEqualsCanonicalizing(
            array_filter(FeedStatus::cases(), fn (FeedStatus $s): bool => $s->isPending()),
            $statuses->all(),
        );
    }

    #[Test]
    public function upload_types_scope_excludes_download_only_feed_types(): void
    {
        $upload = $this->createFeed(['feed_type' => FeedType::LmsReviseFixedPriceItem]);
        $this->createFeed(['feed_type' => FeedType::LmsActiveInventoryReport]);

        $feeds = EbayFeed::uploadTypes()->get();

        $this->assertCount(1, $feeds);
        $this->assertSame($upload->id, $feeds->first()?->id);
    }

    #[Test]
    public function for_credential_scope_isolates_sellers(): void
    {
        $this->createFeed(['credential_id' => 1]);
        $this->createFeed(['credential_id' => 2]);

        $this->assertCount(1, EbayFeed::forCredential(1)->get());
    }

    #[Test]
    public function deleting_a_feed_cascades_to_its_state_history(): void
    {
        $feed = $this->createFeed();
        $feed->transitionTo(FeedStatus::TaskCreated);

        $feed->delete();

        $this->assertDatabaseCount('ebay_feed_state_history', 0);
    }
}
