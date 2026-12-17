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

    /**
     * Icon for a service: its own `icon` when valid, else one derived from the animation key / slug.
     */
    public static function forService(\App\Models\Service $service): string
    {
        if (in_array($service->icon, self::NAMES, true)) {
            return (string) $service->icon;
        }

        $byAnimation = ['windshield' => 'windshield', 'bumper' => 'bumper', 'bodywork' => 'bodywork', 'diagnostic' => 'diagnostic'];
        if ($service->animation && isset($byAnimation[$service->animation->value])) {
            return $byAnimation[$service->animation->value];
        }

        foreach (['vopsi' => 'paint', 'parbriz' => 'windshield', 'bar' => 'bumper', 'tinichi' => 'bodywork', 'caroser' => 'bodywork',
            'constat' => 'claim', 'daun' => 'claim', 'diagno' => 'diagnostic', 'polish' => 'polish', 'plastic' => 'plastic',
            'flot' => 'fleet', 'geam' => 'glass'] as $needle => $icon) {
            if (str_contains((string) $service->slug, $needle)) {
                return $icon;
            }
        }

        return 'tools';
    }

    public static function url(): string
    {
        static $version = null;
        $version ??= (string) (@filemtime(public_path('img/site/icons.svg')) ?: 1);

        return '/img/site/icons.svg?v='.$version;
    }
}
