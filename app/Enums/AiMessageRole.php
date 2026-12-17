<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * Role of a message in an AI conversation.
 */
enum AiMessageRole: string implements HasLabel
{
    use EnumHelpers;

    case System = 'system';
    case User = 'user';
    case Assistant = 'assistant';
    case Tool = 'tool';

    public static function langKey(): string
    {
        return 'enums.ai_message_role';
    }
}
