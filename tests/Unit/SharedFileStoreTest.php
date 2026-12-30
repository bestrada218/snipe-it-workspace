<?php

namespace Tests\Unit;

use App\Services\SharedFileStore;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SharedFileStoreTest extends TestCase
{
    public function test_the_file_cache_uses_it(): void
    {
        $this->assertInstanceOf(SharedFileStore::class, Cache::store('file')->getStore());
    }

    /** What PHP does when another request creates the first level meanwhile. */
    public function test_it_tries_again_when_the_folder_could_not_be_created(): void
    {
        $directory = storage_path('framework/testing/cache-'.uniqid());
        $files = new class extends Filesystem
        {
            public int $attempts = 0;

            public function makeDirectory($path, $mode = 0755, $recursive = false, $force = false)
            {
                return ++$this->attempts === 1 ? false : parent::makeDirectory($path, $mode, $recursive, $force);
            }
        };

        try {
            $store = new SharedFileStore($files, $directory);
            $this->assertTrue($store->add('form', true, 60));
            $this->assertSame(2, $files->attempts);
        } finally {
            (new Filesystem)->deleteDirectory($directory);
        }
    }
}
