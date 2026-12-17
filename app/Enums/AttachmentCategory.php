<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * Standard attachment categories. The `attachments.category` column may also hold a claim_document_types.key, so it is NOT cast to this enum.
 */
enum AttachmentCategory: string implements HasLabel
{
    use EnumHelpers;

    case PhotoDamage = 'photo_damage';
    case PhotoBefore = 'photo_before';
    case PhotoAfter = 'photo_after';
    case Document = 'document';
    case Registration = 'registration';
    case Estimate = 'estimate';
    case QuotePdf = 'quote_pdf';
    case Other = 'other';

    public static function langKey(): string
    {
        return 'enums.attachment_category';
    }
}
