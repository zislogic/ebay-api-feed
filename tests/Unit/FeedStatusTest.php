<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;
use Zislogic\Ebay\Api\Feed\Enums\FeedType;
use Zislogic\Ebay\Api\Feed\Tests\TestCase;

final class FeedStatusTest extends TestCase
{
    #[Test]
    public function it_maps_ebay_statuses_to_cases(): void
    {
        $this->assertSame(FeedStatus::InProcess, FeedStatus::fromEbay('IN_PROCESS'));
        $this->assertSame(FeedStatus::Completed, FeedStatus::fromEbay('COMPLETED'));
        $this->assertSame(FeedStatus::CompletedWithError, FeedStatus::fromEbay('COMPLETED_WITH_ERROR'));
    }

    #[Test]
    public function it_falls_back_to_failed_for_unknown_ebay_statuses(): void
    {
        $this->assertSame(FeedStatus::Failed, FeedStatus::fromEbay('SOMETHING_NEW'));
        $this->assertSame(FeedStatus::Failed, FeedStatus::fromEbay(''));
    }

    #[Test]
    public function it_identifies_terminal_statuses(): void
    {
        $this->assertTrue(FeedStatus::Completed->isTerminal());
        $this->assertTrue(FeedStatus::CompletedWithError->isTerminal());
        $this->assertTrue(FeedStatus::Failed->isTerminal());

        $this->assertFalse(FeedStatus::Queued->isTerminal());
        $this->assertFalse(FeedStatus::TaskCreated->isTerminal());
        $this->assertFalse(FeedStatus::InProcess->isTerminal());
    }

    #[Test]
    public function pending_and_terminal_are_mutually_exclusive(): void
    {
        foreach (FeedStatus::cases() as $status) {
            $this->assertNotSame(
                $status->isPending(),
                $status->isTerminal(),
                "{$status->value} must be either pending or terminal, not both or neither",
            );
        }
    }

    #[Test]
    public function it_identifies_upload_feed_types(): void
    {
        $this->assertTrue(FeedType::LmsReviseFixedPriceItem->isUploadType());
        $this->assertFalse(FeedType::LmsActiveInventoryReport->isUploadType());

        $this->assertSame([FeedType::LmsReviseFixedPriceItem], FeedType::uploadTypes());
    }
}
