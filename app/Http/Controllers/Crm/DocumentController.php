<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Services\Crm\PdfRenderer;
use App\Services\Crm\WorkOrderService;
use App\Support\Money;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generated PDF documents for the back office (live preview of a quote, printable work order sheet).
 */
class DocumentController extends Controller
{
    public function quotePdf(Request $request, Quote $quote, PdfRenderer $pdf): Response
    {
        abort_unless($request->user()?->can('quotes.view'), 403);

        $quote->loadMissing(['customer', 'vehicle', 'lead']);
        $items = $quote->items()->get();

        return $this->pdfResponse($pdf->render('pdf.quote', [
            'quote' => $quote,
            'items' => $items,
            'totals' => Money::totals($items, $quote->discount_total, $quote->vat_rate),
            'company' => PdfRenderer::company(),
        ]), 'Oferta-'.$quote->number.'.pdf');
    }

    public function workOrderPdf(Request $request, WorkOrder $workOrder, WorkOrderService $service): Response
    {
        abort_unless($request->user()?->can('work_orders.view'), 403);

        audit('work_order.pdf_generated', $workOrder);

        return $this->pdfResponse($service->pdf($workOrder), 'Fisa-interventie-'.$workOrder->number.'.pdf');
    }

    protected function pdfResponse(string $bytes, string $name): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
