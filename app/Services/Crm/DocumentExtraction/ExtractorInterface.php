<?php

namespace App\Services\Crm\DocumentExtraction;

use App\Models\Attachment;

/**
 * Extracts structured data from a vehicle registration document (talon). The result is ALWAYS only a proposal:
 * nothing is copied to a vehicle / claim until a human validates it (see DocumentExtractionService::validate()).
 */
interface ExtractorInterface
{
    /** Provider key stored in `document_extractions.provider`. */
    public function name(): string;

    /** False when no OCR / AI provider is configured – the UI then explains that extraction is "neconfigurat". */
    public function isConfigured(): bool;

    /** Sends the document to the provider. Only called after the administrator explicitly confirmed sending the image. */
    public function extract(Attachment $attachment): ExtractionResult;
}
