<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Zislogic\Ebay\Api\Feed\Client\EbayFeedClient;
use Zislogic\Ebay\Api\Feed\Tests\TestCase;

final class EbayFeedServiceProviderTest extends TestCase
{
    #[Test]
    public function it_resolves_feed_client_from_container(): void
    {
        $this->assertInstanceOf(EbayFeedClient::class, $this->app->make(EbayFeedClient::class));
    }

    #[Test]
    public function it_registers_feed_client_as_singleton(): void
    {
        $this->assertSame(
            $this->app->make(EbayFeedClient::class),
            $this->app->make(EbayFeedClient::class),
        );
    }

    #[Test]
    public function it_merges_feed_config(): void
    {
        $this->assertNotNull(config('ebay-feed.storage_path'));
        $this->assertNotNull(config('ebay-feed.poll_interval'));
    }

    #[Test]
    public function it_registers_feed_commands(): void
    {
        $commands = array_keys($this->app[\Illuminate\Contracts\Console\Kernel::class]->all());

        $this->assertContains('ebay:feed:create-task', $commands);
        $this->assertContains('ebay:feed:upload', $commands);
        $this->assertContains('ebay:feed:get-task', $commands);
        $this->assertContains('ebay:feed:download', $commands);
        $this->assertContains('ebay:feed:create-inventory-task', $commands);
        $this->assertContains('ebay:feed:get-inventory-task', $commands);
    }
}
