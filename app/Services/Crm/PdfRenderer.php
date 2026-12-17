<?php

namespace App\Services\Crm;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/**
 * Renders Blade views to PDF with dompdf. Uses the DejaVu Sans font bundled with dompdf so Romanian
 * diacritics (ș ț ă î â) are rendered correctly. No remote resources, no PHP in templates.
 */
class PdfRenderer
{
    public const FONT = 'DejaVu Sans';

    /** @param array<string, mixed> $data */
    public function render(string $view, array $data = []): string
    {
        $cache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($cache);

        $options = new Options;
        $options->setDefaultFont(self::FONT);
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsHtml5ParserEnabled(true);
        $options->setTempDir($cache);
        $options->setFontCache($cache);
        $options->setChroot([$cache]);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Company block for document headers: only non-empty settings are returned (never invented).
     *
     * @return array<string, string>
     */
    public static function company(): array
    {
        $keys = ['name', 'legal_name', 'cui', 'reg_com', 'address', 'city', 'county', 'phone', 'email', 'website', 'iban', 'bank_name'];
        $company = [];

        foreach ($keys as $key) {
            $value = settings('company.'.$key);
            if (is_scalar($value) && trim((string) $value) !== '') {
                $company[$key] = trim((string) $value);
            }
        }

        return $company;
    }
}
