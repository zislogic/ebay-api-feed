<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Commands;

use Illuminate\Console\Command;
use Zislogic\Ebay\Api\Feed\Client\EbayFeedClient;
use Zislogic\Ebay\Api\Feed\Concerns\ResolvesFeedStorage;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;
use Zislogic\Ebay\Api\Feed\Generated\ApiException;
use Zislogic\Ebay\Api\Feed\Models\EbayFeed;
use Zislogic\Ebay\Connector\Concerns\HandlesEbayApiErrors;

final class DownloadFeedFileCommand extends Command
{
    use HandlesEbayApiErrors;
    use ResolvesFeedStorage;

    /** @var string */
    protected $signature = 'ebay:feed:download
        {credential_id : EbayCredential ID (seller)}
        {--limit=5 : Max feeds to download in one run}';

    /** @var string */
    protected $description = 'Download result files for completed feed tasks';

    private const BASE_DIR = 'feed_api/response/';

    public function handle(EbayFeedClient $client): int
    {
        $credentialId = (int) $this->argument('credential_id');
        $limit        = (int) ($this->option('limit') ?? 5);

        $feeds = EbayFeed::forCredential($credentialId)
            ->awaitingDownload()
            ->limit($limit)
            ->get();

        if ($feeds->isEmpty()) {
            $this->line('Everything is downloaded.');

            return self::SUCCESS;
        }

        $this->info("Downloading result file(s) for {$feeds->count()} feed(s)...");

        foreach ($feeds as $feed) {
            $this->line("  Processing task {$feed->task_number}...");
            $this->downloadResultFile($client, $credentialId, $feed);
        }

        $this->info('Done.');

        return self::SUCCESS;
    }

    private function downloadResultFile(EbayFeedClient $client, int $credentialId, EbayFeed $feed): void
    {
        try {
            // The generated SDK throws ApiException(200) for binary responses — this is a known bug.
            // We intentionally catch it and read the file bytes from the exception body.
            $client->task($credentialId)->getResultFile($feed->requireTaskNumber());
            $this->warn("  SDK returned without throwing — no file saved for task {$feed->task_number}.");

            return;
        } catch (ApiException $e) {
            if ((int) $e->getCode() === 204) {
                $this->line("  No content available yet for task {$feed->task_number}.");

                return;
            }

            if ((int) $e->getCode() !== 200) {
                $this->error("  Unexpected error [{$e->getCode()}]: ".$e->getMessage());
                $feed->transitionTo(FeedStatus::Failed);

                return;
            }

            $this->saveResponseBody($e, $feed);
        }
    }

    private function saveResponseBody(ApiException $e, EbayFeed $feed): void
    {
        $headers = $e->getResponseHeaders() ?? [];
        $body    = $e->getResponseBody();

        if ($body === null) {
            $this->warn("  Empty response body for task {$feed->task_number}.");

            return;
        }

        if (is_object($body) && method_exists($body, '__toString')) {
            $body = (string) $body;
        }

        if (! is_string($body)) {
            $this->error("  Unreadable response body for task {$feed->task_number}.");

            return;
        }

        $taskNumber  = $feed->requireTaskNumber();
        $fileName    = $this->resolveFileName($taskNumber, $headers);
        $contentType = $this->resolveHeader($headers, 'Content-Type');
        $isGzip      = $this->detectGzip($body, $contentType, $headers);
        $isZip       = $this->detectZip($body, $contentType);

        $baseDir = $this->feedStoragePath(self::BASE_DIR);

        $savedRelativePath = $isZip
            ? $this->saveZip($body, $fileName, $baseDir, $taskNumber)
            : $this->savePlain($body, $fileName, $baseDir, $isGzip);

        if ($savedRelativePath !== null) {
            $feed->response_feed = $savedRelativePath;
            $feed->save();
            $this->info('  Saved: '.$this->feedStoragePath($savedRelativePath));
        }
    }

    /**
     * @param array<string, mixed> $headers
     */
    private function resolveFileName(string $taskNumber, array $headers): string
    {
        $cd = $this->resolveHeader($headers, 'Content-Disposition');

        if ($cd !== null) {
            if (preg_match('/filename\*=UTF-8\'\'([^;\r\n]+)/i', $cd, $m)) {
                return rawurldecode($m[1]);
            }
            if (preg_match('/filename="?([^";]+)"?/i', $cd, $m)) {
                return $m[1];
            }
        }

        return $taskNumber;
    }

    /**
     * @param array<string, mixed> $headers
     */
    private function resolveHeader(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $values) {
            if (strcasecmp((string) $key, $name) === 0) {
                return is_array($values) ? ($values[0] ?? null) : (string) $values;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $headers
     */
    private function detectGzip(string $body, ?string $contentType, array $headers): bool
    {
        if (str_contains((string) $this->resolveHeader($headers, 'Content-Encoding'), 'gzip')) {
            return true;
        }

        if ($contentType !== null && stripos($contentType, 'gzip') !== false) {
            return true;
        }

        return strlen($body) >= 2 && strncmp($body, "\x1f\x8b", 2) === 0;
    }

    private function detectZip(string $body, ?string $contentType): bool
    {
        if ($contentType !== null && stripos($contentType, 'zip') !== false) {
            return true;
        }

        return strlen($body) >= 2 && strncmp($body, 'PK', 2) === 0;
    }

    private function saveZip(string $body, string $fileName, string $baseDir, string $taskNumber): ?string
    {
        $zipName = preg_match('/\.zip$/i', $fileName) ? $fileName : $fileName.'.zip';
        $zipPath = $baseDir.$zipName;
        file_put_contents($zipPath, $body);

        if (! class_exists('ZipArchive')) {
            $this->warn("  ZipArchive not available — saved ZIP as-is.");

            return self::BASE_DIR.basename($zipPath);
        }

        $zip = new \ZipArchive;
        if ($zip->open($zipPath) !== true) {
            $this->warn("  Could not open ZIP for task {$taskNumber} — saving as-is.");

            return self::BASE_DIR.basename($zipPath);
        }

        $savedName = null;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }

            $entryName = $stat['name'];

            if (str_ends_with($entryName, '/') || ! preg_match('/\.xml$/i', $entryName)) {
                continue;
            }

            $xml = $zip->getFromIndex($i);

            if ($xml !== false) {
                $flat = basename($entryName);
                file_put_contents($baseDir.$flat, $xml);
                $savedName = $flat;
            }

            break;
        }

        $zip->close();
        @unlink($zipPath);

        return $savedName !== null ? self::BASE_DIR.$savedName : null;
    }

    private function savePlain(string $body, string $fileName, string $baseDir, bool $isGzip): string
    {
        if ($isGzip) {
            $decoded = @gzdecode($body);

            if ($decoded !== false) {
                $body     = $decoded;
                $fileName = (string) preg_replace('/\.gz$/i', '', $fileName);
            } else {
                $this->warn('  Failed to gzdecode response — saving raw bytes.');
            }
        }

        if (! str_contains($fileName, '.')) {
            $fileName .= '.xml';
        }

        file_put_contents($baseDir.$fileName, $body);

        return self::BASE_DIR.$fileName;
    }
}
