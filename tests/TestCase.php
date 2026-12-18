<?php

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    private static bool $diskCleanupRegistered = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->isolateFakeDisks();
    }

    /**
     * Storage::fake() roots every fake disk at storage/framework/testing/disks/<disk> and empties that folder on
     * each call, so two PHPUnit processes on the same checkout (several developers / agents, an IDE run next to a
     * CLI run) delete each other's files mid-test. Storage::fake() appends the parallel-testing token to the root,
     * so a per-process token gives every process its own folders (…/disks/<disk>_test_p<pid>) for every
     * Storage::fake() call in the suite. Under paratest the real token is kept.
     *
     * The public and private disks are faked for every test, so a test that forgets to fake them can never write
     * into the real storage/app tree either.
     */
    protected function isolateFakeDisks(): void
    {
        if (ParallelTesting::token() === false || ParallelTesting::token() === null) {
            $token = 'p'.getmypid();
            ParallelTesting::resolveTokenUsing(static fn (): string => $token);
        }

        Storage::fake('public');
        Storage::fake('private');

        if (! self::$diskCleanupRegistered) {
            self::$diskCleanupRegistered = true;
            $suffix = '_test_'.ParallelTesting::token();
            $base = storage_path('framework/testing/disks');

            register_shutdown_function(static function () use ($base, $suffix): void {
                foreach (glob($base.'/*'.$suffix) ?: [] as $directory) {
                    (new Filesystem)->deleteDirectory($directory);
                }
            });
        }
    }
}
