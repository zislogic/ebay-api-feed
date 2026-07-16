<?php

declare(strict_types=1);

namespace Zislogic\Ebay\Api\Feed\Concerns;

trait ResolvesFeedStorage
{
    /**
     * Absolute path to $relativePath inside the configured feed storage directory,
     * creating the containing directory if it does not exist yet. A trailing slash
     * means $relativePath is itself a directory.
     */
    protected function feedStoragePath(string $relativePath = ''): string
    {
        $base = storage_path((string) config('ebay-feed.storage_path', 'ebay/feeds'));
        $full = rtrim($base, '/').'/'.ltrim($relativePath, '/');

        $dir = $relativePath === '' || str_ends_with($relativePath, '/')
            ? rtrim($full, '/')
            : dirname($full);

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $full;
    }
}
