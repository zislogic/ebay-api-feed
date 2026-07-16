<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Exceptions;

use RuntimeException;
use Zislogic\Ebay\Api\Feed\Generated\ApiException;

final class EbayFeedException extends RuntimeException
{
    public static function fromApiException(ApiException $e): self
    {
        return new self(
            sprintf('eBay Feed API error [%d]: %s', $e->getCode(), $e->getMessage()),
            $e->getCode(),
            $e,
        );
    }

    public static function missingLocationHeader(string $feedType): self
    {
        return new self(sprintf('eBay did not return a Location header for feed type %s', $feedType));
    }

    public static function taskNumberMissing(int $feedId): self
    {
        return new self(sprintf('Feed #%d has no eBay task number yet', $feedId));
    }

    public static function taskNotFound(string $taskNumber): self
    {
        return new self(sprintf('Feed task not found in local DB: %s', $taskNumber));
    }

    public static function taskNotComplete(string $taskNumber, string $status): self
    {
        return new self(sprintf('Feed task %s is not complete (status: %s)', $taskNumber, $status));
    }

    public static function requestFeedMissing(string $taskNumber, string $path): self
    {
        return new self(sprintf('Request feed file not found for task %s: %s', $taskNumber, $path));
    }

    public static function uploadFileUnreadable(string $taskNumber, string $path): self
    {
        return new self(sprintf('Could not open feed file for task %s: %s', $taskNumber, $path));
    }

    public static function downloadFailed(string $taskNumber, string $reason): self
    {
        return new self(sprintf('Feed file download failed for task %s: %s', $taskNumber, $reason));
    }
}
