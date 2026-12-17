<?php

namespace App\Services\Crm\DocumentExtraction;

use App\Models\Attachment;

/**
 * Used when no AI provider is configured: never sends anything anywhere.
 */
class NullExtractor implements ExtractorInterface
{
    public function name(): string
    {
        return 'none';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function extract(Attachment $attachment): ExtractionResult
    {
        return ExtractionResult::failure(__('crm.extraction.not_configured'));
    }
}
