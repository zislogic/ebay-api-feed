<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Commands;

use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Console\Command;
use Zislogic\Ebay\Api\Feed\Client\EbayFeedClient;
use Zislogic\Ebay\Api\Feed\Concerns\ResolvesFeedStorage;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;
use Zislogic\Ebay\Api\Feed\Models\EbayFeed;
use Zislogic\Ebay\Connector\Concerns\HandlesEbayApiErrors;

final class UploadFeedFileCommand extends Command
{
    use HandlesEbayApiErrors;
    use ResolvesFeedStorage;

    /** @var string */
    protected $signature = 'ebay:feed:upload
        {credential_id : EbayCredential ID (seller)}
        {--limit=5 : Max feeds to process in one run}';

    /** @var string */
    protected $description = 'Gzip and upload pending feed files to eBay';

    public function handle(EbayFeedClient $client): int
    {
        $credentialId = (int) $this->argument('credential_id');
        $limit        = (int) ($this->option('limit') ?? 5);

        $feeds = EbayFeed::forCredential($credentialId)
            ->awaitingUpload()
            ->limit($limit)
            ->get();

        if ($feeds->isEmpty()) {
            $this->line('No feeds awaiting upload.');

            return self::SUCCESS;
        }

        $this->info("Uploading {$feeds->count()} feed file(s)...");

        foreach ($feeds as $feed) {
            $this->line("  Processing task {$feed->task_number}...");

            $filePath = $this->feedStoragePath((string) $feed->request_feed);

            if (! file_exists($filePath)) {
                $this->error("  Request feed file not found: {$filePath}");
                $feed->transitionTo(FeedStatus::Failed);
                continue;
            }

            $gzPath = $filePath.'.gz';
            $gz = gzopen($gzPath, 'wb9');

            if ($gz === false) {
                $this->error("  Failed to create gzip file: {$gzPath}");
                $feed->transitionTo(FeedStatus::Failed);
                continue;
            }

            $contents = file_get_contents($filePath);
            gzwrite($gz, $contents !== false ? $contents : '');
            gzclose($gz);

            $this->line(sprintf(
                '  Compressed: %d → %d bytes',
                filesize($filePath),
                filesize($gzPath),
            ));

            try {
                $this->callWithRetry(
                    fn () => $client->uploadFeedFile($credentialId, $feed->requireTaskNumber(), $gzPath),
                );

                $feed->uploaded = true;
                $feed->save();
                $feed->transitionTo(FeedStatus::InProcess);

                $this->line('  Uploaded successfully.');
            } catch (GuzzleException $e) {
                $this->error("  Upload failed [{$e->getCode()}]: ".$e->getMessage());
                $feed->transitionTo(FeedStatus::Failed);
            } finally {
                @unlink($gzPath);
            }
        }

        $this->info('Done.');

        return self::SUCCESS;
    }
}
