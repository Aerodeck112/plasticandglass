<?php

/**
 * Generates public/img/brand/og-default.jpg (1200×630), the default Open Graph image used when a page has no image of
 * its own and `seo.default_og_image_media_id` is empty (see App\Services\Seo\SeoService::image()).
 *
 * Build-time only (GD + a TTF font on the developer machine); the result is committed, the runtime never runs this.
 *
 *   php resources/brand/make-og-default.php ["optional tagline"]
 *
 * Content: the real logo (legacy-site original) centred on the dark brand background (--pg-graphite-900) with the
 * signal-red rule; the optional tagline is the seeded `site.tagline`. Nothing else is written on it.
 */
$root = dirname(__DIR__, 2);
$source = $root.'/migration/legacy-site/assets/uploads/2024/04/303075417_567164145085941_7993386516788343095_n.jpg';
$target = $root.'/public/img/brand/og-default.jpg';
$tagline = $argv[1] ?? '';
$font = null;

foreach (['/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf'] as $candidate) {
    if (is_file($candidate)) {
        $font = $candidate;
        break;
    }
}

[$w, $h] = [1200, 630];
[$bgR, $bgG, $bgB] = [0x14, 0x16, 0x1A];

$logo = imagecreatefromjpeg($source);
// The logo artwork inside the 1004×1004 square original (white car outline + red band on black).
[$sx, $sy, $sw, $sh] = [56, 296, 900, 410];
$dw = 960;
$dh = (int) round($sh * $dw / $sw);

$scaled = imagecreatetruecolor($dw, $dh);
imagecopyresampled($scaled, $logo, 0, 0, $sx, $sy, $dw, $dh, $sw, $sh);

$canvas = imagecreatetruecolor($w, $h);
imagefill($canvas, 0, 0, imagecolorallocate($canvas, $bgR, $bgG, $bgB));

// "Lighten" blend: the black of the original becomes the brand graphite, white and red stay as they are.
$ox = (int) (($w - $dw) / 2);
$oy = $tagline !== '' && $font ? 52 : (int) (($h - $dh) / 2);

for ($y = 0; $y < $dh; $y++) {
    for ($x = 0; $x < $dw; $x++) {
        $rgb = imagecolorat($scaled, $x, $y);
        $r = max(($rgb >> 16) & 0xFF, $bgR);
        $g = max(($rgb >> 8) & 0xFF, $bgG);
        $b = max($rgb & 0xFF, $bgB);
        imagesetpixel($canvas, $ox + $x, $oy + $y, ($r << 16) | ($g << 8) | $b);
    }
}

if ($tagline !== '' && $font) {
    $size = 27;
    $box = imagettfbbox($size, 0, $font, $tagline);
    while (($box[2] - $box[0]) > $w - 160 && $size > 16) {
        $box = imagettfbbox(--$size, 0, $font, $tagline);
    }
    $tx = (int) (($w - ($box[2] - $box[0])) / 2);
    $ty = $oy + $dh + 62;
    imagefilledrectangle($canvas, (int) ($w / 2) - 36, $ty - 62, (int) ($w / 2) + 36, $ty - 58, imagecolorallocate($canvas, 0xF0, 0x08, 0x09));
    imagettftext($canvas, $size, 0, $tx, $ty, imagecolorallocate($canvas, 0xE9, 0xEB, 0xED), $font, $tagline);
}

// Signal-red rule along the bottom edge (same accent as the site's CTA band / footer).
imagefilledrectangle($canvas, 0, $h - 8, $w, $h, imagecolorallocate($canvas, 0xF0, 0x08, 0x09));

imageinterlace($canvas, true);
imagejpeg($canvas, $target, 88);
echo $target.' '.filesize($target)." bytes\n";
