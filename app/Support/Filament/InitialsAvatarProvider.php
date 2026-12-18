<?php

namespace App\Support\Filament;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Default avatars generated locally (inline SVG with the initials) instead of Filament's default ui-avatars.com
 * provider: staff names never leave the server and the panel needs no third-party host in its CSP.
 */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $initials = str(Filament::getNameForDefaultAvatar($record))
            ->trim()
            ->explode(' ')
            ->map(function (string $segment): string {
                $letters = preg_replace('/^[^\p{L}\p{N}]+/u', '', $segment);

                return filled($letters) ? mb_strtoupper(mb_substr((string) $letters, 0, 1)) : '';
            })
            ->filter()
            ->take(2)
            ->join('');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
            .'<rect width="64" height="64" fill="#14161a"/>'
            .'<text x="32" y="33" fill="#ffffff" font-family="system-ui,-apple-system,Segoe UI,Arial,sans-serif" font-size="26" font-weight="600"'
            .' text-anchor="middle" dominant-baseline="central">'.e($initials !== '' ? $initials : '?').'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
