<?php

namespace App\Services\Crm;

use App\Models\Claim;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Builds the export archive of a claim file: PDF summary + every document / photo, grouped by document type.
 * The archive is written to a temporary directory under storage/ and must be deleted by the caller after streaming.
 */
class ClaimExportService
{
    public function __construct(protected PdfRenderer $pdf) {}

    public function summaryPdf(Claim $claim): string
    {
        $claim->loadMissing(['customer', 'vehicle', 'insurer', 'assignee', 'statusChanges.user']);

        return $this->pdf->render('pdf.claim-summary', [
            'claim' => $claim,
            'attachments' => $claim->attachments()->orderBy('category')->orderBy('id')->get(),
            'required' => $claim->requiredDocumentTypes(),
            'missing' => $claim->missingRequiredDocuments(),
            'company' => PdfRenderer::company(),
        ]);
    }

    /** @return string absolute path of the temporary ZIP file */
    public function build(Claim $claim): string
    {
        $directory = storage_path('app/temp/claim-exports');
        File::ensureDirectoryExists($directory);
        $path = $directory.'/'.Str::uuid()->toString().'.zip';

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the export archive.');
        }

        $zip->addFromString('Rezumat-dosar-'.$claim->number.'.pdf', $this->summaryPdf($claim));

        $used = [];
        foreach ($claim->attachments()->orderBy('id')->get() as $attachment) {
            $disk = Storage::disk($attachment->disk ?: 'private');
            if (! $disk->exists($attachment->path)) {
                continue;
            }

            $folder = Str::slug((string) $attachment->category_label) ?: 'altele';
            $name = $folder.'/'.$attachment->original_name;
            if (isset($used[$name])) {
                $name = $folder.'/'.$attachment->getKey().'-'.$attachment->original_name;
            }
            $used[$name] = true;

            $zip->addFromString($name, (string) $disk->get($attachment->path));
        }

        $zip->close();

        return $path;
    }

    public function downloadName(Claim $claim): string
    {
        return 'Dosar-'.$claim->number.'.zip';
    }
}
