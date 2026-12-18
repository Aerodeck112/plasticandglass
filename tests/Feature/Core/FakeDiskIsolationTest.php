<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FakeDiskIsolationTest extends TestCase
{
    public function test_public_and_private_disks_are_faked_in_a_per_process_folder_by_default(): void
    {
        foreach (['public', 'private'] as $disk) {
            $root = Storage::disk($disk)->path('');

            $this->assertStringContainsString('framework/testing/disks/'.$disk.'_test_p'.getmypid(), $root);
            $this->assertStringNotContainsString(storage_path('app'), $root);
        }
    }

    public function test_an_explicit_storage_fake_also_lands_in_the_per_process_folder(): void
    {
        $root = Storage::fake('local')->path('');

        $this->assertStringContainsString('disks/local_test_p'.getmypid(), $root);
    }
}
