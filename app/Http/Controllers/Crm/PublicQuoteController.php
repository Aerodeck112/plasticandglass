<?php

namespace App\Http\Controllers\Crm;

use App\Enums\QuoteStatus;
use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Services\Crm\PdfRenderer;
use App\Services\Crm\QuoteService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public quote page reached from the link in the e-mail. The token is only ever looked up by its sha256 hash
 * (Quote::findByPublicToken); an unknown token is a plain 404.
 */
class PublicQuoteController extends Controller
{
    public function show(string $token, QuoteService $service): Response
    {
        $quote = $this->resolve($token);
        $service->markViewed($quote);

        return $this->page($quote->refresh(), $token);
    }

    public function accept(Request $request, string $token, QuoteService $service): RedirectResponse|Response
    {
        $quote = $this->resolve($token);

        if (! $quote->isAwaitingAnswer()) {
            return $this->back($token, 'warning', $this->unavailableMessage($quote));
        }

        $data = $request->validate([
            'accepted_name' => ['required', 'string', 'min:3', 'max:255'],
            'confirm' => ['accepted'],
        ], attributes: ['accepted_name' => __('crm.public_quote.accept_name'), 'confirm' => __('crm.public_quote.accept_confirm')]);

        return $service->accept($quote, trim($data['accepted_name']), $request->ip())
            ? $this->back($token, 'success', __('crm.public_quote.accept_success'))
            : $this->back($token, 'warning', __('crm.public_quote.already_answered'));
    }

    public function reject(Request $request, string $token, QuoteService $service): RedirectResponse|Response
    {
        $quote = $this->resolve($token);

        if (! $quote->isAwaitingAnswer()) {
            return $this->back($token, 'warning', $this->unavailableMessage($quote));
        }

        $data = $request->validate(['reject_reason' => ['nullable', 'string', 'max:500']],
            attributes: ['reject_reason' => __('crm.public_quote.reject_reason')]);

        return $service->reject($quote, $data['reject_reason'] ?? null)
            ? $this->back($token, 'success', __('crm.public_quote.reject_success'))
            : $this->back($token, 'warning', __('crm.public_quote.already_answered'));
    }

    protected function resolve(string $token): Quote
    {
        $quote = Quote::findByPublicToken($token);

        // Drafts are never public, even with a (stale) token.
        abort_if($quote === null || $quote->status === QuoteStatus::Draft, 404);

        return $quote;
    }

    protected function page(Quote $quote, string $token): Response
    {
        $quote->loadMissing(['customer', 'vehicle']);
        $items = $quote->items()->get();

        $state = match (true) {
            $quote->status === QuoteStatus::Accepted => 'accepted',
            $quote->status === QuoteStatus::Rejected => 'rejected',
            $quote->status === QuoteStatus::Cancelled => 'cancelled',
            $quote->isExpired() => 'expired',
            $quote->isAwaitingAnswer() => 'open',
            default => 'closed',
        };

        return response()
            ->view('filament.crm.public.quote', [
                'quote' => $quote,
                'items' => $items,
                'totals' => Money::totals($items, $quote->discount_total, $quote->vat_rate),
                'company' => PdfRenderer::company(),
                'token' => $token,
                'state' => $state,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    protected function back(string $token, string $type, string $message): RedirectResponse
    {
        return redirect()->route('crm.quote.public', ['token' => $token])->with('crm_quote_'.$type, $message);
    }

    protected function unavailableMessage(Quote $quote): string
    {
        return match (true) {
            $quote->status === QuoteStatus::Cancelled => __('crm.public_quote.cancelled'),
            $quote->isExpired() => __('crm.public_quote.expired'),
            in_array($quote->status, [QuoteStatus::Accepted, QuoteStatus::Rejected], true) => __('crm.public_quote.already_answered'),
            default => __('crm.public_quote.not_available'),
        };
    }
}
