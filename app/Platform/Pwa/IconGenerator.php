<?php

namespace App\Platform\Pwa;

use GdImage;
use RuntimeException;

/**
 * Generates the admin PWA icon set with GD.
 *  - monogram(): an original, programmatically drawn "PG" mark (placeholder until the brand audit);
 *  - fromSource(): the same set derived from a logo file (`php artisan platform:pwa-icons <file>`).
 */
class IconGenerator
{
    /** file name => [size, maskable] */
    public const SET = [
        'icon-192.png' => [192, false],
        'icon-512.png' => [512, false],
        'maskable-192.png' => [192, true],
        'maskable-512.png' => [512, true],
        'apple-touch-icon.png' => [180, true],
        'favicon-32.png' => [32, false],
    ];

    public function __construct(protected string $background = '#111827', protected string $accent = '#f59e0b') {}

    /**
     * @return list<string> written files
     */
    public function monogram(string $directory): array
    {
        return $this->write($directory, fn (bool $maskable): GdImage => $this->drawMonogram($maskable));
    }

    /**
     * @return list<string> written files
     */
    public function fromSource(string $source, string $directory): array
    {
        if (! is_file($source)) {
            throw new RuntimeException("Fișierul sursă nu există: {$source}");
        }

        $logo = @imagecreatefromstring((string) file_get_contents($source));

        if ($logo === false) {
            throw new RuntimeException('Fișierul sursă nu este o imagine pe care GD o poate citi (PNG, JPG, WebP, GIF).');
        }

        imagepalettetotruecolor($logo);

        return $this->write($directory, function (bool $maskable) use ($logo): GdImage {
            $size = 1024;
            $canvas = $this->canvas($size, $maskable);
            // Maskable icons keep the artwork inside the 80% safe zone.
            $box = (int) ($size * ($maskable ? 0.6 : 0.72));
            $ratio = min($box / imagesx($logo), $box / imagesy($logo));
            $w = (int) round(imagesx($logo) * $ratio);
            $h = (int) round(imagesy($logo) * $ratio);
            imagealphablending($canvas, true);
            imagecopyresampled($canvas, $logo, (int) (($size - $w) / 2), (int) (($size - $h) / 2), 0, 0, $w, $h, imagesx($logo), imagesy($logo));

            return $canvas;
        });
    }

    /**
     * @param  callable(bool): GdImage  $draw
     * @return list<string>
     */
    protected function write(string $directory, callable $draw): array
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('Extensia GD este necesară pentru generarea pictogramelor.');
        }

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("Directorul nu poate fi creat: {$directory}");
        }

        $masters = [false => $draw(false), true => $draw(true)];
        $written = [];

        foreach (self::SET as $name => [$size, $maskable]) {
            $master = $masters[$maskable];
            $icon = imagecreatetruecolor($size, $size);
            imagealphablending($icon, false);
            imagesavealpha($icon, true);
            imagefill($icon, 0, 0, imagecolorallocatealpha($icon, 0, 0, 0, 127));
            imagecopyresampled($icon, $master, 0, 0, 0, 0, $size, $size, imagesx($master), imagesy($master));
            imagepng($icon, $directory.'/'.$name, 9);
            imagedestroy($icon);
            $written[] = $directory.'/'.$name;
        }

        return $written;
    }

    protected function canvas(int $size, bool $maskable): GdImage
    {
        $image = imagecreatetruecolor($size, $size);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagealphablending($image, true);
        $bg = $this->color($image, $this->background);

        if ($maskable) {
            imagefilledrectangle($image, 0, 0, $size, $size, $bg);

            return $image;
        }

        // Rounded square.
        $r = (int) ($size * 0.22);
        imagefilledrectangle($image, $r, 0, $size - $r - 1, $size - 1, $bg);
        imagefilledrectangle($image, 0, $r, $size - 1, $size - $r - 1, $bg);

        foreach ([[$r, $r], [$size - $r - 1, $r], [$r, $size - $r - 1], [$size - $r - 1, $size - $r - 1]] as [$cx, $cy]) {
            imagefilledellipse($image, $cx, $cy, $r * 2, $r * 2, $bg);
        }

        return $image;
    }

    protected function drawMonogram(bool $maskable): GdImage
    {
        $size = 1024;
        $image = $this->canvas($size, $maskable);
        $bg = $this->color($image, $this->background);
        $fg = $this->color($image, $this->accent);
        $soft = $this->color($image, '#9ca3af');

        // Everything is drawn on a 1000-unit grid, scaled into the safe zone for maskable icons.
        $scale = $maskable ? 0.72 : 0.9;
        $offset = ($size - 1000 * $scale) / 2;
        $p = fn (float $v): int => (int) round($offset + $v * $scale);
        $d = fn (float $v): int => (int) round($v * $scale);

        // "P": stem + bowl.
        imagefilledrectangle($image, $p(200), $p(280), $p(275), $p(720), $fg);
        imagefilledellipse($image, $p(330), $p(400), $d(330), $d(240), $fg);
        imagefilledrectangle($image, $p(200), $p(280), $p(330), $p(520), $fg);
        imagefilledellipse($image, $p(335), $p(400), $d(175), $d(95), $bg);
        imagefilledrectangle($image, $p(275), $p(353), $p(335), $p(447), $bg);

        // "G": ring with an opening and a bar.
        imagefilledellipse($image, $p(680), $p(500), $d(400), $d(440), $fg);
        imagefilledellipse($image, $p(680), $p(500), $d(250), $d(290), $bg);
        imagefilledrectangle($image, $p(690), $p(380), $p(900), $p(490), $bg);
        imagefilledrectangle($image, $p(680), $p(490), $p(880), $p(560), $fg);

        // Glass edge: a thin baseline.
        imagefilledrectangle($image, $p(200), $p(790), $p(880), $p(802), $soft);

        return $image;
    }

    protected function color(GdImage $image, string $hex): int
    {
        $hex = ltrim($hex, '#');

        return imagecolorallocate($image, (int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2)));
    }
}
