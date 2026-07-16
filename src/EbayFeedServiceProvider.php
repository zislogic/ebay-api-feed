<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed;

use Illuminate\Support\ServiceProvider;
use Zislogic\Ebay\Api\Feed\Client\EbayFeedClient;
use Zislogic\Ebay\Api\Feed\Commands\CreateFeedTaskCommand;
use Zislogic\Ebay\Api\Feed\Commands\CreateInventoryTaskCommand;
use Zislogic\Ebay\Api\Feed\Commands\DownloadFeedFileCommand;
use Zislogic\Ebay\Api\Feed\Commands\GetFeedTaskCommand;
use Zislogic\Ebay\Api\Feed\Commands\GetInventoryTaskCommand;
use Zislogic\Ebay\Api\Feed\Commands\UploadFeedFileCommand;
use Zislogic\Ebay\Connector\Services\EbayHttpClient;

final class EbayFeedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/ebay-feed.php', 'ebay-feed');

        $this->app->singleton(EbayFeedClient::class, function ($app): EbayFeedClient {
            /** @var EbayHttpClient $httpClient */
            $httpClient = $app->make(EbayHttpClient::class);

            /** @var array<string, mixed> $config */
            $config      = $app['config']['ebay'];
            $environment = (string) ($config['environment'] ?? 'sandbox');
            $apiBaseUrl  = (string) $config['urls'][$environment]['api'];
            $verifySsl   = (bool) ($config['verify_ssl'] ?? true);

            return new EbayFeedClient($httpClient, $apiBaseUrl, $verifySsl);
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/ebay-feed.php' => config_path('ebay-feed.php'),
        ], 'ebay-feed-config');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'ebay-feed-migrations');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                CreateFeedTaskCommand::class,
                UploadFeedFileCommand::class,
                GetFeedTaskCommand::class,
                DownloadFeedFileCommand::class,
                CreateInventoryTaskCommand::class,
                GetInventoryTaskCommand::class,
            ]);
        }
    }
}
