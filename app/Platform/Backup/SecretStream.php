<?php

namespace App\Platform\Backup;

/**
 * Password based file encryption with libsodium secretstream (XChaCha20-Poly1305), processed in
 * 64 KiB chunks so memory use is constant regardless of file size.
 *
 * File layout:
 *   magic "PGENC001" (8) | salt (16) | opslimit (uint32 LE) | memlimit (uint32 LE, bytes)
 *   | secretstream header (24) | chunk* (each: plaintext chunk + 17 bytes), last chunk tagged FINAL
 *
 * Key = Argon2id(password, salt, opslimit, memlimit) via sodium_crypto_pwhash. A wrong password or
 * any modified / truncated / reordered chunk makes decryption fail with a BackupException.
 */
final class SecretStream
{
    public const MAGIC = 'PGENC001';

    public const CHUNK = 65536;

    public static function isEncryptedFile(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $magic = fread($handle, 8);
        fclose($handle);

        return $magic === self::MAGIC;
    }

    public static function encryptFile(string $source, string $destination, string $password): void
    {
        if ($password === '') {
            throw new BackupException('Parola de criptare este goală.');
        }

        $in = @fopen($source, 'rb');
        $out = @fopen($destination, 'wb');

        if ($in === false || $out === false) {
            throw new BackupException('Fișierele pentru criptare nu pot fi deschise.');
        }

        try {
            $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
            $ops = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE;
            $mem = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE;
            $key = self::deriveKey($password, $salt, $ops, $mem);

            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            sodium_memzero($key);

            self::write($out, self::MAGIC.$salt.pack('VV', $ops, $mem).$header);

            $size = (int) filesize($source);
            $read = 0;

            do {
                $chunk = fread($in, self::CHUNK);

                if ($chunk === false) {
                    throw new BackupException('Eroare la citirea fișierului sursă.');
                }

                $read += strlen($chunk);
                $final = $read >= $size || feof($in);

                self::write($out, sodium_crypto_secretstream_xchacha20poly1305_push(
                    $state,
                    $chunk,
                    '',
                    $final ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE,
                ));
            } while (! $final);
        } catch (\Throwable $e) {
            fclose($in);
            fclose($out);
            @unlink($destination);

            throw $e instanceof BackupException ? $e : new BackupException('Criptarea a eșuat: '.$e->getMessage(), 0, $e);
        }

        fclose($in);
        fclose($out);
    }

    /**
     * Decrypt $source into $destination (or only authenticate every chunk when $destination is null).
     */
    public static function decryptFile(string $source, ?string $destination, string $password): void
    {
        $in = @fopen($source, 'rb');

        if ($in === false) {
            throw new BackupException('Fișierul criptat nu poate fi deschis.');
        }

        $out = null;

        try {
            $prefix = (string) fread($in, 8 + SODIUM_CRYPTO_PWHASH_SALTBYTES + 8 + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

            if (strlen($prefix) !== 56 || ! str_starts_with($prefix, self::MAGIC)) {
                throw new BackupException('Fișierul nu este o copie de siguranță criptată validă.');
            }

            $salt = substr($prefix, 8, 16);
            ['ops' => $ops, 'mem' => $mem] = unpack('Vops/Vmem', substr($prefix, 24, 8));
            $header = substr($prefix, 32, 24);

            // Refuse absurd KDF parameters from a crafted file (DoS).
            if ($ops < 1 || $ops > 16 || $mem < 8192 || $mem > 1073741824) {
                throw new BackupException('Parametrii de criptare din fișier sunt invalizi.');
            }

            if ($password === '') {
                throw new BackupException('Copia de siguranță este criptată, dar nu este configurată nicio parolă.');
            }

            $key = self::deriveKey($password, $salt, $ops, $mem);
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            sodium_memzero($key);

            if ($destination !== null) {
                $out = @fopen($destination, 'wb');

                if ($out === false) {
                    throw new BackupException('Fișierul de destinație nu poate fi scris.');
                }
            }

            $finished = false;
            $frame = self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;

            while (! feof($in)) {
                $chunk = self::readExactly($in, $frame);

                if ($chunk === '') {
                    break;
                }

                if ($finished) {
                    throw new BackupException('Date suplimentare după sfârșitul fluxului criptat.');
                }

                $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);

                if ($result === false) {
                    throw new BackupException('Decriptare eșuată: parolă greșită sau fișier corupt.');
                }

                [$plain, $tag] = $result;

                if ($out !== null) {
                    self::write($out, $plain);
                }

                $finished = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }

            if (! $finished) {
                throw new BackupException('Fișierul criptat este trunchiat.');
            }
        } catch (\Throwable $e) {
            fclose($in);

            if ($out !== null) {
                fclose($out);
                @unlink((string) $destination);
            }

            throw $e instanceof BackupException ? $e : new BackupException('Decriptarea a eșuat: '.$e->getMessage(), 0, $e);
        }

        fclose($in);

        if ($out !== null) {
            fclose($out);
        }
    }

    private static function deriveKey(string $password, string $salt, int $ops, int $mem): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES,
            $password,
            $salt,
            $ops,
            $mem,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13,
        );
    }

    /**
     * @param  resource  $handle
     */
    private static function readExactly($handle, int $length): string
    {
        $data = '';

        while (strlen($data) < $length && ! feof($handle)) {
            $part = fread($handle, $length - strlen($data));

            if ($part === false) {
                throw new BackupException('Eroare la citirea fișierului criptat.');
            }

            $data .= $part;
        }

        return $data;
    }

    /**
     * @param  resource  $handle
     */
    private static function write($handle, string $data): void
    {
        if (fwrite($handle, $data) !== strlen($data)) {
            throw new BackupException('Scriere incompletă (spațiu pe disc insuficient?).');
        }
    }
}
