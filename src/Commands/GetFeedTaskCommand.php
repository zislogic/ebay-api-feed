<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Commands;

use Illuminate\Console\Command;
use Zislogic\Ebay\Api\Feed\Client\EbayFeedClient;
use Zislogic\Ebay\Api\Feed\Enums\FeedStatus;
use Zislogic\Ebay\Api\Feed\Generated\ApiException;
use Zislogic\Ebay\Api\Feed\Models\EbayFeed;
use Zislogic\Ebay\Connector\Concerns\HandlesEbayApiErrors;

final class GetFeedTaskCommand extends Command
{
    use HandlesEbayApiErrors;

    /** @var string */
    protected $signature = 'ebay:feed:get-task
        {credential_id : EbayCredential ID (seller)}
        {--limit=5 : Max feeds to poll in one run}';

    /** @var string */
    protected $description = 'Poll eBay for status updates on pending upload-type feed tasks';

    public function handle(EbayFeedClient $client): int
    {
        $credentialId = (int) $this->argument('credential_id');
        $limit        = (int) ($this->option('limit') ?? 5);

        $feeds = EbayFeed::forCredential($credentialId)
            ->where('status', FeedStatus::InProcess->value)
            ->uploadTypes()
            ->whereNotNull('task_number')
            ->limit($limit)
            ->get();

        if ($feeds->isEmpty()) {
            $this->line('No in-process upload feed tasks found.');

            return self::SUCCESS;
        }

        $this->info("Polling {$feeds->count()} feed task(s)...");

        foreach ($feeds as $feed) {
            try {
                $task = $this->callWithRetry(
                    fn () => $client->task($credentialId)->getTask($feed->requireTaskNumber()),
                );
            } catch (ApiException $e) {
                $this->error("  Failed for task {$feed->task_number} [{$e->getCode()}]: ".$e->getMessage());
                $feed->transitionTo(FeedStatus::Failed);
                continue;
            }

            $newStatus = FeedStatus::fromEbay((string) ($task->getStatus() ?? ''));

            if ($newStatus !== $feed->status) {
                $feed->transitionTo($newStatus);
            }

            $this->line("  Task {$feed->task_number}: {$newStatus->value}");
        }

        $this->info('Done.');

        return self::SUCCESS;
    }
}
