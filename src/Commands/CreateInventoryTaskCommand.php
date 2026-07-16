<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Commands;

use Illuminate\Console\Command;
use Zislogic\Ebay\Api\Feed\Client\EbayFeedClient;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;
use Zislogic\Ebay\Api\Feed\Enums\FeedType;
use Zislogic\Ebay\Api\Feed\Exceptions\EbayFeedException;
use Zislogic\Ebay\Api\Feed\Generated\ApiException;
use Zislogic\Ebay\Api\Feed\Generated\Model\CreateInventoryTaskRequest;
use Zislogic\Ebay\Api\Feed\Models\EbayFeed;
use Zislogic\Ebay\Connector\Concerns\HandlesEbayApiErrors;

final class CreateInventoryTaskCommand extends Command
{
    use HandlesEbayApiErrors;

    /** @var string */
    protected $signature = 'ebay:feed:create-inventory-task
        {credential_id : EbayCredential ID (seller)}';

    /** @var string */
    protected $description = 'Create an LMS_ACTIVE_INVENTORY_REPORT download task on eBay';

    public function handle(EbayFeedClient $client): int
    {
        $credentialId = (int) $this->argument('credential_id');

        $this->info('Creating LMS_ACTIVE_INVENTORY_REPORT task...');

        $request = new CreateInventoryTaskRequest;
        $request->setFeedType(FeedType::LmsActiveInventoryReport->value);
        $request->setSchemaVersion('');

        try {
            $response = $this->callWithRetry(
                fn () => $client->inventoryTask($credentialId)
                    ->createInventoryTaskWithHttpInfo($request),
            );
        } catch (ApiException $e) {
            throw EbayFeedException::fromApiException($e);
        }

        /** @var array<int, mixed> $response */
        $taskNumber = $this->extractTaskNumberFromLocation($response);

        if ($taskNumber === null) {
            $this->error('No Location header returned by eBay.');

            return self::FAILURE;
        }

        EbayFeed::updateOrCreate(
            ['task_number' => $taskNumber],
            [
                'credential_id' => $credentialId,
                'feed_type'     => FeedType::LmsActiveInventoryReport,
                'status'        => FeedStatus::TaskCreated,
            ],
        );

        $this->info("Inventory task created: {$taskNumber}");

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
                $parts    = explode('/', (string) $location);

                return end($parts) ?: null;
            }
        }

        return null;
    }
}
