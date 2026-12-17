<?php

namespace App\Services\Media;

use RuntimeException;
use Throwable;

/**
 * A file was refused by the media library. The message is a translated (Romanian) text that is safe to show to the user.
 */
class MediaException extends RuntimeException
{
    public string $reason = 'processing_failed';

    /**
     * @param  array<string, mixed>  $replace
     */
    public static function make(string $reason, array $replace = [], ?Throwable $previous = null): self
    {
        $exception = new self((string) __('cms.media.errors.'.$reason, $replace), 0, $previous);
        $exception->reason = $reason;

        return $exception;
    }
}
