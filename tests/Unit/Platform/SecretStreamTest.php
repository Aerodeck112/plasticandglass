<?php

namespace Tests\Unit\Platform;

use App\Platform\Backup\BackupException;
use App\Platform\Backup\SecretStream;
use PHPUnit\Framework\TestCase;

class SecretStreamTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/pg-ss-'.bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_round_trip_over_several_chunks(): void
    {
        $plain = $this->dir.'/plain.bin';
        file_put_contents($plain, random_bytes(SecretStream::CHUNK * 2 + 1234));

        SecretStream::encryptFile($plain, $this->dir.'/enc.bin', 'parolă lungă și sigură');

        $this->assertTrue(SecretStream::isEncryptedFile($this->dir.'/enc.bin'));
        $this->assertFalse(SecretStream::isEncryptedFile($plain));
        $this->assertStringNotContainsString(substr((string) file_get_contents($plain), 0, 64), (string) file_get_contents($this->dir.'/enc.bin'));

        SecretStream::decryptFile($this->dir.'/enc.bin', $this->dir.'/out.bin', 'parolă lungă și sigură');

        $this->assertSame(hash_file('sha256', $plain), hash_file('sha256', $this->dir.'/out.bin'));
    }

    public function test_exact_chunk_multiple_and_empty_file_round_trip(): void
    {
        foreach ([0, SecretStream::CHUNK] as $size) {
            $plain = $this->dir.'/p'.$size;
            file_put_contents($plain, $size ? random_bytes($size) : '');
            SecretStream::encryptFile($plain, $plain.'.enc', 'pw');
            SecretStream::decryptFile($plain.'.enc', $plain.'.out', 'pw');
            $this->assertSame(hash_file('sha256', $plain), hash_file('sha256', $plain.'.out'));
        }
    }

    public function test_wrong_password_fails_cleanly_without_output(): void
    {
        $plain = $this->dir.'/plain.bin';
        file_put_contents($plain, str_repeat('date confidențiale ', 5000));
        SecretStream::encryptFile($plain, $this->dir.'/enc.bin', 'corect');

        try {
            SecretStream::decryptFile($this->dir.'/enc.bin', $this->dir.'/out.bin', 'greșit');
            $this->fail('Decryption with a wrong password must fail.');
        } catch (BackupException $e) {
            $this->assertFileDoesNotExist($this->dir.'/out.bin');
        }
    }

    public function test_tampering_and_truncation_are_detected(): void
    {
        $plain = $this->dir.'/plain.bin';
        file_put_contents($plain, random_bytes(SecretStream::CHUNK + 500));
        SecretStream::encryptFile($plain, $this->dir.'/enc.bin', 'pw');
        $bytes = (string) file_get_contents($this->dir.'/enc.bin');

        $flipped = $bytes;
        $flipped[strlen($flipped) - 40] = chr(ord($flipped[strlen($flipped) - 40]) ^ 1);
        file_put_contents($this->dir.'/flipped.bin', $flipped);

        // Dropping the final chunk must be detected (missing FINAL tag), not silently accepted.
        file_put_contents($this->dir.'/truncated.bin', substr($bytes, 0, strlen($bytes) - (500 + 17)));

        foreach (['flipped.bin', 'truncated.bin'] as $file) {
            try {
                SecretStream::decryptFile($this->dir.'/'.$file, $this->dir.'/out.bin', 'pw');
                $this->fail($file.' must not decrypt.');
            } catch (BackupException) {
                $this->assertFileDoesNotExist($this->dir.'/out.bin');
            }
        }
    }

    public function test_verification_mode_without_destination(): void
    {
        $plain = $this->dir.'/plain.bin';
        file_put_contents($plain, 'abc');
        SecretStream::encryptFile($plain, $this->dir.'/enc.bin', 'pw');

        SecretStream::decryptFile($this->dir.'/enc.bin', null, 'pw');
        $this->expectException(BackupException::class);
        SecretStream::decryptFile($this->dir.'/enc.bin', null, 'nope');
    }
}
