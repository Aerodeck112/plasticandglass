<?php

namespace App\Platform\Health;

/**
 * Reads the end of the newest application log and masks anything that looks like a secret or
 * personal data before it is shown in the admin panel.
 */
class LogTail
{
    public function latestFile(): ?string
    {
        $files = glob(storage_path('logs/*.log')) ?: [];
        usort($files, fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        return $files[0] ?? null;
    }

    /**
     * @return list<string> masked lines, oldest first
     */
    public function tail(int $lines = 200, int $maxBytes = 262144): array
    {
        $file = $this->latestFile();

        if ($file === null || ! is_readable($file)) {
            return [];
        }

        $size = (int) filesize($file);
        $handle = fopen($file, 'rb');

        if ($handle === false) {
            return [];
        }

        fseek($handle, max(0, $size - $maxBytes));
        $chunk = (string) stream_get_contents($handle);
        fclose($handle);

        $rows = preg_split('/\r\n|\n/', trim($chunk)) ?: [];

        if ($size > $maxBytes) {
            array_shift($rows); // first line is probably cut
        }

        return array_map(fn (string $line): string => self::mask(mb_substr($line, 0, 2000)), array_slice($rows, -max(1, $lines)));
    }

    public static function mask(string $line): string
    {
        $patterns = [
            '/\bBearer\s+[A-Za-z0-9._~+\/=-]+/i' => 'Bearer [MASCAT]',
            // key=value / "key":"value" pairs with secret-looking names
            '/((?:pass(?:word|wd)?|parol[aă]|secret|token|api[_-]?key|authorization|cookie|app_key|private[_-]?key|signature|session)[A-Za-z0-9_\-]*["\']?\s*[:=]>?\s*)("[^"]*"|\'[^\']*\'|[^\s,;&\]\)}]+)/iu' => '$1[MASCAT]',
            '/base64:[A-Za-z0-9+\/=]{20,}/' => 'base64:[MASCAT]',
            '/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{5,}/' => '[JWT MASCAT]',
            '/\b(sk|pk|rk)[-_][A-Za-z0-9_-]{16,}/' => '[CHEIE MASCATĂ]',
            '/:\/\/([^:\/\s@]+):([^@\s\/]+)@/' => '://$1:[MASCAT]@',
            '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/' => '[e-mail]',
            '/(?<![\d.])(?:\+?4?0)7\d{2}[ .-]?\d{3}[ .-]?\d{3}(?!\d)/' => '[telefon]',
            '/\b[a-f0-9]{40,}\b/i' => '[hash]',
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $line);
    }
}
