<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Commands;

use Illuminate\Console\Command;
use Zislogic\Ebay\Api\Feed\Client\EbayFeedClient;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;
use Zislogic\Ebay\Api\Feed\Exceptions\EbayFeedException;
use Zislogic\Ebay\Api\Feed\Generated\ApiException;
use Zislogic\Ebay\Api\Feed\Generated\Model\CreateTaskRequest;
use Zislogic\Ebay\Api\Feed\Models\EbayFeed;
use Zislogic\Ebay\Connector\Concerns\HandlesEbayApiErrors;

final class CreateFeedTaskCommand extends Command
{
    use HandlesEbayApiErrors;

    /** @var string */
    protected $signature = 'ebay:feed:create-task
        {credential_id : EbayCredential ID (seller)}
        {marketplace_id : eBay marketplace ID (e.g. EBAY_DE)}';

    /** @var string */
    protected $description = 'Create eBay feed tasks for all queued upload-type feeds';

    public function handle(EbayFeedClient $client): int
    {
        $credentialId = (int) $this->argument('credential_id');
        /** @var string $marketplaceId */
        $marketplaceId = $this->argument('marketplace_id');

        $feeds = EbayFeed::forCredential($credentialId)
            ->where('status', FeedStatus::Queued->value)
            ->uploadTypes()
            ->whereNull('task_number')
            ->get();

        if ($feeds->isEmpty()) {
            $this->line('No queued feed tasks found.');

            return self::SUCCESS;
        }

        $this->info("Creating eBay tasks for {$feeds->count()} feed(s)...");

        foreach ($feeds as $feed) {
            $request = new CreateTaskRequest;
            $request->setFeedType($feed->feed_type->value);

            try {
                $response = $this->callWithRetry(
                    fn () => $client->task($credentialId)
                        ->createTaskWithHttpInfo($marketplaceId, $request),
                );
            } catch (ApiException $e) {
                $this->error("Failed for feed #{$feed->id}: ".$e->getMessage());
                $feed->transitionTo(FeedStatus::Failed);
                continue;
            }

            /** @var array<int, mixed> $response */
            $taskNumber = $this->extractTaskNumberFromLocation($response);

            if ($taskNumber === null) {
                $this->error("No Location header returned for feed #{$feed->id}.");
                $feed->transitionTo(FeedStatus::Failed);
                continue;
            }

            $feed->task_number = $taskNumber;
            $feed->save();
            $feed->transitionTo(FeedStatus::TaskCreated);

            $this->line("  Feed #{$feed->id} → task {$taskNumber}");
        }

        $this->info('Done.');

        return self::SUCCESS;
    }

    /** @param array<int, mixed> $httpInfo */
    private function extractTaskNumberFromLocation(array $httpInfo): ?string
    {
        /** @var array<string, mixed> $headers */
        $headers = $httpInfo[2] ?? [];

        foreach ($headers as $key => $values) {
            if (strcasecmp((string) $key, 'location') === 0) {
                $location = is_array($values) ? ($values[0] ?? '') : (string) $values;
                $parts = explode('/', (string) $location);

                return end($parts) ?: null;
            }
        }

        return null;
    }
}
