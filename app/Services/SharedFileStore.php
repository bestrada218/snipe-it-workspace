<?php

namespace App\Services;

use Illuminate\Cache\FileStore;

/**
 * Laravel's file cache, for many requests at once. Right after the cache is
 * cleared, two requests can create the two levels of the same folder at the
 * same time; PHP then gives up on the one that lost and its page failed.
 */
class SharedFileStore extends FileStore
{
    protected function ensureCacheDirectoryExists($path)
    {
        for ($attempt = 1; $attempt < 5 && ! is_dir(dirname($path)); $attempt++) {
            parent::ensureCacheDirectoryExists($path);
            clearstatcache(true, dirname($path));
        }
    }
}
