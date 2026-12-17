<?php

namespace Tests\Unit\Platform;

use App\Platform\Security\SafeZip;
use App\Platform\Security\SafeZipException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class SafeZipTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/pg-zip-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/out', 0700, true);
    }

    protected function tearDown(): void
    {
        $this->rm($this->dir);
        parent::tearDown();
    }

    private function rm(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }

        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $item) {
            $this->rm($path.'/'.$item);
        }

        @rmdir($path);
    }

    /** @param array<string, string> $entries */
    private function zip(array $entries, ?callable $tweak = null): string
    {
        $path = $this->dir.'/'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);

        foreach ($entries as $name => $content) {
            str_ends_with((string) $name, '/') ? $zip->addEmptyDir((string) $name) : $zip->addFromString((string) $name, $content);
        }

        if ($tweak) {
            $tweak($zip);
        }

        $zip->close();

        return $path;
    }

    public function test_a_normal_archive_is_extracted(): void
    {
        $zip = $this->zip(['a.txt' => 'A', 'dir/' => '', 'dir/b.txt' => 'BB', 'dir/sub/c.txt' => 'CCC']);

        $written = SafeZip::extract($zip, $this->dir.'/out');

        $this->assertEqualsCanonicalizing(['a.txt', 'dir/b.txt', 'dir/sub/c.txt'], $written);
        $this->assertSame('CCC', file_get_contents($this->dir.'/out/dir/sub/c.txt'));
        $this->assertSame('BB', SafeZip::read($zip, 'dir/b.txt'));
        $this->assertNull(SafeZip::read($zip, 'missing.txt'));
        $this->assertSame([], glob($this->dir.'/out/*.part') ?: []);
    }

    public static function maliciousNames(): array
    {
        return [
            'parent traversal' => ['../evil.php'],
            'nested traversal' => ['a/../../evil.php'],
            'deep traversal' => ['a/b/../../../../etc/passwd'],
            'absolute' => ['/etc/cron.d/evil'],
            'windows drive' => ['C:/Windows/evil.dll'],
            'backslash traversal' => ['..\\..\\evil.php'],
            'dot segment' => ['a/./b.txt'],
            'empty segment' => ['a//b.txt'],
            'home' => ['~/.ssh/authorized_keys'],
            'stream wrapper' => ['phar://x/y.php'],
            'control char' => ["a\nb.txt"],
        ];
    }

    #[DataProvider('maliciousNames')]
    public function test_zip_slip_and_unsafe_names_are_rejected_before_anything_is_written(string $name): void
    {
        $zip = $this->zip(['ok.txt' => 'fine', $name => 'pwned']);

        try {
            SafeZip::extract($zip, $this->dir.'/out');
            $this->fail('Expected rejection for '.$name);
        } catch (SafeZipException) {
            $this->assertSame([], array_values(array_diff(scandir($this->dir.'/out') ?: [], ['.', '..'])), 'nothing may be extracted from a rejected archive');
            $this->assertFileDoesNotExist($this->dir.'/evil.php');
        }
    }

    public function test_symlink_entries_are_rejected(): void
    {
        $zip = $this->zip(['link' => '/etc/passwd', 'link2/x.txt' => 'data'], function (ZipArchive $zip): void {
            $zip->setExternalAttributesName('link', ZipArchive::OPSYS_UNIX, (0120777 << 16));
        });

        $this->expectException(SafeZipException::class);
        $this->expectExceptionMessage('legătură simbolică');
        SafeZip::inspect($zip);
    }

    public function test_device_and_fifo_entries_are_rejected(): void
    {
        $zip = $this->zip(['fifo' => ''], function (ZipArchive $zip): void {
            $zip->setExternalAttributesName('fifo', ZipArchive::OPSYS_UNIX, (0010644 << 16));
        });

        $this->expectException(SafeZipException::class);
        SafeZip::inspect($zip);
    }

    public function test_extraction_refuses_to_write_through_an_existing_symlinked_directory(): void
    {
        mkdir($this->dir.'/outside');
        symlink($this->dir.'/outside', $this->dir.'/out/dir');
        $zip = $this->zip(['dir/evil.txt' => 'x']);

        try {
            SafeZip::extract($zip, $this->dir.'/out');
            $this->fail('Expected rejection.');
        } catch (SafeZipException) {
            $this->assertFileDoesNotExist($this->dir.'/outside/evil.txt');
        }
    }

    public function test_extraction_refuses_to_overwrite_a_symlink_target(): void
    {
        file_put_contents($this->dir.'/victim.txt', 'original');
        symlink($this->dir.'/victim.txt', $this->dir.'/out/a.txt');
        $zip = $this->zip(['a.txt' => 'overwritten']);

        try {
            SafeZip::extract($zip, $this->dir.'/out');
            $this->fail('Expected rejection.');
        } catch (SafeZipException) {
            $this->assertSame('original', file_get_contents($this->dir.'/victim.txt'));
        }
    }

    public function test_zip_bombs_are_rejected_by_ratio_and_size_limits(): void
    {
        $zip = $this->zip(['bomb.bin' => str_repeat("\0", 20 * 1024 * 1024)]);

        try {
            SafeZip::inspect($zip);
            $this->fail('Ratio limit not enforced.');
        } catch (SafeZipException $e) {
            $this->assertStringContainsString('bombă', $e->getMessage());
        }

        $small = $this->zip(['a.bin' => random_bytes(4000), 'b.bin' => random_bytes(4000)]);

        foreach ([['max_file_bytes' => 3000], ['max_total_bytes' => 7000], ['max_entries' => 1]] as $options) {
            try {
                SafeZip::extract($small, $this->dir.'/out', $options);
                $this->fail('Limit not enforced: '.json_encode($options));
            } catch (SafeZipException) {
                $this->assertFileDoesNotExist($this->dir.'/out/a.bin');
            }
        }
    }

    public function test_duplicates_case_collisions_and_file_directory_conflicts_are_rejected(): void
    {
        foreach ([['App/x.php' => '1', 'app/X.php' => '2'], ['a' => 'file', 'a/b.txt' => 'child']] as $entries) {
            try {
                SafeZip::inspect($this->zip($entries));
                $this->fail('Expected rejection: '.json_encode(array_keys($entries)));
            } catch (SafeZipException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_encrypted_entries_are_rejected(): void
    {
        $zip = $this->zip(['secret.txt' => 'x'], function (ZipArchive $zip): void {
            $zip->setEncryptionName('secret.txt', ZipArchive::EM_AES_256, 'pw');
        });

        $this->expectException(SafeZipException::class);
        SafeZip::inspect($zip);
    }

    public function test_allowed_roots_validator_and_filter(): void
    {
        $zip = $this->zip(['manifest.json' => '{}', 'payload/a.txt' => 'a', 'payload/b.txt' => 'b']);

        $this->assertCount(3, SafeZip::inspect($zip, ['allowed_roots' => ['manifest.json', 'payload']]));

        $written = SafeZip::extract($zip, $this->dir.'/out', [], fn (string $name): bool => $name === 'payload/a.txt');
        $this->assertSame(['payload/a.txt'], $written);
        $this->assertFileDoesNotExist($this->dir.'/out/payload/b.txt');

        try {
            SafeZip::inspect($zip, ['allowed_roots' => ['payload']]);
            $this->fail('Root allow-list not enforced.');
        } catch (SafeZipException) {
        }

        $this->expectException(SafeZipException::class);
        SafeZip::inspect($zip, ['validator' => fn (string $name): ?string => str_ends_with($name, 'b.txt') ? 'interzis' : null]);
    }

    public function test_non_zip_files_are_rejected(): void
    {
        file_put_contents($this->dir.'/fake.zip', '<?php echo 1;');

        $this->expectException(SafeZipException::class);
        SafeZip::inspect($this->dir.'/fake.zip');
    }
}
