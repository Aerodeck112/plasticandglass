<?php

namespace App\Platform\Backup\Destinations;

/**
 * External (off-site) backup destination.
 */
interface Destination
{
    public function label(): string;

    /**
     * Prove that the destination is reachable and writable (uploads and deletes a tiny probe file).
     * Returns a short Romanian success message; throws RuntimeException with a clear message otherwise.
     */
    public function test(): string;

    /**
     * Upload a file. May stop at $deadline and return false; calling it again with the same $state
     * resumes (where the protocol allows it). Returns true when the upload is complete.
     *
     * @param  array<string, mixed>  $state
     */
    public function upload(string $localPath, string $remoteName, array &$state, ?float $deadline = null): bool;
}
