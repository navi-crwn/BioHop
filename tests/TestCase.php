<?php

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Views render without a built public/build manifest (CI runs no npm build).
        $this->withoutVite();
    }

    /**
     * Points storage_path() at an empty folder for this test only, for tests that write there (storage/app/changelog.json):
     * with --parallel the other processes read the real folder at the same moment.
     */
    protected function useOwnStorage(): string
    {
        $dir = sys_get_temp_dir().'/biohop-test-'.bin2hex(random_bytes(6));
        mkdir($dir.'/app', 0775, true);
        $this->app->useStoragePath($dir);
        $this->beforeApplicationDestroyed(fn () => (new Filesystem)->deleteDirectory($dir));

        return $dir;
    }
}
