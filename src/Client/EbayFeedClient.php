<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Client;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Zislogic\Ebay\Api\Feed\Exceptions\EbayFeedException;
use Zislogic\Ebay\Api\Feed\Generated\Api\InventoryTaskApi;
use Zislogic\Ebay\Api\Feed\Generated\Api\OrderTaskApi;
use Zislogic\Ebay\Api\Feed\Generated\Api\ScheduleApi;
use Zislogic\Ebay\Api\Feed\Generated\Api\TaskApi;
use Zislogic\Ebay\Api\Feed\Generated\Configuration;
use Zislogic\Ebay\Connector\Services\EbayHttpClient;

final class EbayFeedClient
{
    private readonly Configuration $configuration;

    private readonly Client $guzzleClient;

    public function __construct(
        private readonly EbayHttpClient $httpClient,
        string $apiBaseUrl,
        bool $verifySsl = true,
    ) {
        $this->configuration = new Configuration;
        $this->configuration->setHost($apiBaseUrl.'/sell/feed/v1');
        $this->guzzleClient = new Client(['verify' => $verifySsl]);
    }

    public function task(int $credentialId): TaskApi
    {
        $this->refreshToken($credentialId);

        return new TaskApi($this->guzzleClient, $this->configuration);
    }

    public function orderTask(int $credentialId): OrderTaskApi
    {
        $this->refreshToken($credentialId);

        return new OrderTaskApi($this->guzzleClient, $this->configuration);
    }

    public function inventoryTask(int $credentialId): InventoryTaskApi
    {
        $this->refreshToken($credentialId);

        return new InventoryTaskApi($this->guzzleClient, $this->configuration);
    }

    public function schedule(int $credentialId): ScheduleApi
    {
        $this->refreshToken($credentialId);

        return new ScheduleApi($this->guzzleClient, $this->configuration);
    }

    /**
     * Upload a gzipped feed file to an existing eBay task.
     *
     * Hand-crafted rather than generated: the Feed API OpenAPI spec declares no request
     * body for POST /task/{task_id}/upload_file, so the generated TaskApi::uploadFile()
     * takes no file argument and can never send one. Regenerating will not fix this.
     *
     * @throws GuzzleException
     */
    public function uploadFeedFile(int $credentialId, string $taskNumber, string $gzFilePath): void
    {
        $this->refreshToken($credentialId);

        $handle = fopen($gzFilePath, 'rb');

        if ($handle === false) {
            throw EbayFeedException::uploadFileUnreadable($taskNumber, $gzFilePath);
        }

        try {
            $this->guzzleClient->request(
                'POST',
                $this->configuration->getHost().'/task/'.rawurlencode($taskNumber).'/upload_file',
                [
                    'headers' => [
                        'Authorization' => 'Bearer '.$this->configuration->getAccessToken(),
                    ],
                    'multipart' => [
                        [
                            'name'     => 'file',
                            'contents' => $handle,
                            'filename' => basename($gzFilePath),
                            'headers'  => ['Content-Type' => 'application/gzip'],
                        ],
                    ],
                ],
            );
        } finally {
            fclose($handle);
        }
    }

    private function refreshToken(int $credentialId): void
    {
        $this->configuration->setAccessToken(
            $this->httpClient->getSellerAccessToken($credentialId)
        );
    }
}
