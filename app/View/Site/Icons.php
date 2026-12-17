<?php

namespace App\View\Site;

/**
 * Names available in public/img/site/icons.svg (original icon set, 24px grid, 1.5 stroke).
 */
class Icons
{
    public const NAMES = [
        'windshield',
        'bumper',
        'bodywork',
        'paint',
        'diagnostic',
        'polish',
        'plastic',
        'glass',
        'car',
        'van',
        'fleet',
        'claim',
        'document',
        'camera',
        'calendar',
        'clock',
        'shield',
        'check',
        'tools',
        'gauge',
        'handshake',
        'layers',
        'uv',
        'drop',
        'weld',
        'sand',
        'phone',
        'whatsapp',
        'mail',
        'pin',
        'route',
        'arrow-right',
        'arrow-left',
        'chevron-down',
        'chevron-right',
        'close',
        'menu',
        'play',
        'pause',
        'replay',
        'search',
        'plus',
        'external',
        'expand',
        'info',
        'user',
        'building',
        'marker',
        'facebook',
        'instagram',
        'youtube',
        'tiktok',
    ];

    public const FALLBACK = 'marker';

    public static function resolve(?string $name): string
    {
        return in_array($name, self::NAMES, true) ? (string) $name : self::FALLBACK;
    }

    public static function url(): string
    {
        static $version = null;
        $version ??= (string) (@filemtime(public_path('img/site/icons.svg')) ?: 1);

        return '/img/site/icons.svg?v='.$version;
    }
}
