<?php

namespace App\Http\Controllers\Portal;

use App\Enums\QuoteStatus;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Services\Crm\QuoteService;
use App\Services\Portal\PortalDocuments;
use App\Services\Portal\PortalStaffNotifier;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quotes in the portal. Acceptance / refusal reuse the CRM rules (App\Services\Crm\QuoteService: atomic status
 * guard, accepted_at / ip / name, lead stage → quote_accepted, audit, owner notification).
 */
class QuoteController extends PortalController
{
    public function __construct(protected PortalDocuments $documents) {}

    protected function quote(Request $request, int $id): Quote
    {
        return $this->documents->quotes($this->customer($request))->whereKey($id)->firstOrFail();
    }

    public function show(Request $request, int $quote): View
    {
        $quote = $this->quote($request, $quote);

        if (class_exists(QuoteService::class)) {
            app(QuoteService::class)->markViewed($quote);
        } elseif ($quote->status === QuoteStatus::Sent && ! $quote->isExpired()) {
            $quote->forceFill(['status' => QuoteStatus::Viewed, 'viewed_at' => now()])->save();
        }

        $quote->refresh()->load(['vehicle', 'lead']);
        $items = $quote->items()->get();

        return view('portal.quote', [
            'quote' => $quote,
            'items' => $items,
            'totals' => Money::totals($items, $quote->discount_total, $quote->vat_rate),
            'canAnswer' => $quote->isAwaitingAnswer(),
        ]);
    }

    public function pdf(Request $request, int $quote): Response
    {
        $quote = $this->quote($request, $quote);

        abort_unless(class_exists(QuoteService::class), 404);

        $service = app(QuoteService::class);
        $pdf = $service->latestPdf($quote) ?: $service->generatePdf($quote);
        $disk = Storage::disk($pdf->disk ?: 'private');

        abort_unless($disk->exists($pdf->path), 404);

        return $disk->download($pdf->path, 'Oferta-'.$quote->number.'.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function accept(Request $request, int $quote): RedirectResponse
    {
        $quote = $this->quote($request, $quote);
        $back = redirect()->route('portal.quotes.show', ['quote' => $quote->getKey()]);

        $data = $request->validate([
            'accepted_name' => ['required', 'string', 'max:255'],
            'confirm' => ['accepted'],
        ], $this->messages(), ['accepted_name' => __('portal.quote.name_label')]);

        if (! $quote->isAwaitingAnswer()) {
            return $back->with('portal.notice', __('portal.quote.not_answerable'));
        }

        $name = trim($data['accepted_name']);

        if (class_exists(QuoteService::class)) {
            $ok = app(QuoteService::class)->accept($quote, $name, $request->ip());
        } else {
            $ok = Quote::query()->whereKey($quote->getKey())
                ->whereIn('status', [QuoteStatus::Sent->value, QuoteStatus::Viewed->value])
                ->whereNull('accepted_at')
                ->update(['status' => QuoteStatus::Accepted->value, 'accepted_at' => now(), 'accepted_ip' => $request->ip(), 'accepted_name' => $name]) === 1;

            if ($ok) {
                audit('quote.accepted_online', $quote, ['accepted_name' => $name, 'via' => 'portal']);
                $stage = PipelineStage::findByKey('quote_accepted');

                if ($quote->lead && $stage && ! $quote->lead->isClosed()) {
                    $quote->lead->moveToStage($stage);
                }
            }
        }

        if (! $ok) {
            return $back->with('portal.notice', __('portal.quote.not_answerable'));
        }

        app(PortalStaffNotifier::class)->notify('quote.accepted', null, __('portal.staff.quote_accepted', ['number' => $quote->number]), PortalStaffNotifier::adminUrlFor($quote));

        return $back->with('portal.success', __('portal.quote.accepted'));
    }

    public function reject(Request $request, int $quote): RedirectResponse
    {
        $quote = $this->quote($request, $quote);
        $back = redirect()->route('portal.quotes.show', ['quote' => $quote->getKey()]);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']], $this->messages(), ['reason' => __('portal.quote.reason_label')]);

        if (! $quote->isAwaitingAnswer()) {
            return $back->with('portal.notice', __('portal.quote.not_answerable'));
        }

        if (class_exists(QuoteService::class)) {
            $ok = app(QuoteService::class)->reject($quote, $data['reason'] ?? null);
        } else {
            $ok = Quote::query()->whereKey($quote->getKey())
                ->whereIn('status', [QuoteStatus::Sent->value, QuoteStatus::Viewed->value])
                ->update(['status' => QuoteStatus::Rejected->value, 'rejected_at' => now(), 'reject_reason' => $data['reason'] ?? null]) === 1;

            if ($ok) {
                audit('quote.rejected_online', $quote, ['via' => 'portal']);
            }
        }

        if (! $ok) {
            return $back->with('portal.notice', __('portal.quote.not_answerable'));
        }

        app(PortalStaffNotifier::class)->notify('quote.rejected', null, __('portal.staff.quote_rejected', ['number' => $quote->number]), PortalStaffNotifier::adminUrlFor($quote));

        return $back->with('portal.success', __('portal.quote.rejected'));
    }
}
