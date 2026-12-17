<?php

namespace App\Platform\Update;

use App\Platform\Security\SafeZip;
use App\Platform\Security\SafeZipException;
use ZipArchive;

/**
 * Verifies an update package BEFORE anything is extracted:
 *  1. ZIP structure through SafeZip (only manifest.json, manifest.sig and payload/**);
 *  2. detached Ed25519 signature of manifest.json against the pinned publisher key;
 *  3. manifest schema + path allow-list (PackageManifest);
 *  4. payload ⇄ manifest: every payload file is listed, every listed file is present, and the
 *     SHA-256 + size of each entry match (streamed, nothing is written).
 */
class PackageVerifier
{
    /**
     * @return array{manifest: PackageManifest, signed: bool, sha256: string}
     */
    public function verify(string $zipPath): array
    {
        try {
            $entries = SafeZip::inspect($zipPath, [
                'allowed_roots' => ['manifest.json', 'manifest.sig', 'payload'],
                'max_total_bytes' => 1024 * 1024 * 1024,
                'max_file_bytes' => 128 * 1024 * 1024,
            ]);

            $manifestJson = SafeZip::read($zipPath, 'manifest.json', 32 * 1024 * 1024);
            $signature = SafeZip::read($zipPath, 'manifest.sig', 4096);
        } catch (SafeZipException $e) {
            throw new UpdateException('Pachet respins: '.$e->getMessage(), 0, $e);
        }

        if ($manifestJson === null) {
            throw new UpdateException('Pachetul nu conține manifest.json.');
        }

        $signed = $this->verifySignature($manifestJson, $signature);
        $manifest = PackageManifest::parse($manifestJson);

        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::RDONLY);

        try {
            $seen = [];

            foreach ($entries as $entry) {
                if ($entry['dir'] || in_array($entry['name'], ['manifest.json', 'manifest.sig'], true)) {
                    continue;
                }

                $path = substr($entry['name'], strlen('payload/'));

                if (! isset($manifest->files[$path])) {
                    throw new UpdateException("Pachetul conține un fișier care nu apare în manifest: {$path}");
                }

                $expected = $manifest->files[$path];

                if ($entry['size'] !== $expected['size']) {
                    throw new UpdateException("Dimensiune diferită față de manifest: {$path}");
                }

                $stream = $zip->getStream($zip->getNameIndex($entry['index']));

                if ($stream === false) {
                    throw new UpdateException("Fișierul nu poate fi citit din pachet: {$path}");
                }

                $ctx = hash_init('sha256');
                hash_update_stream($ctx, $stream, $expected['size'] + 1);
                fclose($stream);

                if (! hash_equals($expected['sha256'], hash_final($ctx))) {
                    throw new UpdateException("Sumă de control SHA-256 diferită față de manifest (fișier modificat): {$path}");
                }

                $seen[$path] = true;
            }

            foreach ($manifest->files as $path => $info) {
                if (! isset($seen[$path])) {
                    throw new UpdateException("Fișier listat în manifest, dar absent din pachet: {$path}");
                }
            }
        } finally {
            $zip->close();
        }

        return ['manifest' => $manifest, 'signed' => $signed, 'sha256' => (string) hash_file('sha256', $zipPath)];
    }

    /**
     * True when a valid signature is present; false for an unsigned package that is explicitly
     * allowed (development). Throws for a bad signature or a disallowed unsigned package.
     */
    public function verifySignature(string $manifestJson, ?string $signature): bool
    {
        if ($signature === null || trim($signature) === '') {
            if (config('platform.allow_unsigned_updates', false) === true) {
                return false;
            }

            throw new UpdateException('Pachetul nu este semnat. Sunt acceptate doar pachete semnate de producător.');
        }

        $rawSignature = base64_decode(trim($signature), true);
        $publicKey = base64_decode((string) config('platform.update_public_key'), true);

        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new UpdateException('Cheia publică a producătorului nu este configurată corect (platform.update_public_key).');
        }

        if ($rawSignature === false || strlen($rawSignature) !== SODIUM_CRYPTO_SIGN_BYTES
            || ! sodium_crypto_sign_verify_detached($rawSignature, $manifestJson, $publicKey)) {
            throw new UpdateException('Semnătura pachetului este invalidă: pachetul a fost modificat sau nu provine de la producător.');
        }

        return true;
    }
}
