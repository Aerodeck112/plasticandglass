<?php

namespace App\Http\Controllers\Portal;

use App\Services\Portal\PortalDocuments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class DocumentController extends PortalController
{
    public function index(Request $request, PortalDocuments $documents): View
    {
        $customer = $this->customer($request);

        return view('portal.documents', [
            'documents' => $documents->query($customer)->latest('id')->limit(200)->get(),
            'quotes' => $documents->quotes($customer)->latest('id')->limit(50)->get(),
        ]);
    }

    /** Streams a private file after re-checking ownership and the customer-visible flag. */
    public function download(Request $request, int $attachment, PortalDocuments $documents): Response
    {
        $file = $documents->find($this->customer($request), $attachment);

        abort_unless($file && Storage::disk($file->disk ?: 'private')->exists($file->path), 404);

        $inline = $request->boolean('inline') && in_array($file->mime, ['image/jpeg', 'image/png', 'image/webp'], true);
        $name = preg_replace('/[^\pL\pN _.()-]+/u', '', (string) $file->original_name) ?: 'document';

        return Storage::disk($file->disk ?: 'private')->response($file->path, $name, [
            'Content-Type' => $inline ? $file->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'no-store, private',
        ], $inline ? 'inline' : 'attachment');
    }
}
