<?php

namespace App\Filament\Resources\Crm\Quotes\Pages;

use App\Services\Crm\QuoteService;
use Filament\Notifications\Notification;

/**
 * Blocks saving a quote whose discount exceeds settings('crm.max_discount_percent') unless the user holds
 * `quotes.approve_discount`.
 */
trait ChecksDiscountApproval
{
    protected bool $discountApproved = false;

    protected function guardDiscount(): void
    {
        $items = array_values((array) ($this->data['items'] ?? []));
        $discount = $this->data['discount_total'] ?? 0;

        if (! QuoteService::discountNeedsApproval($items, $discount)) {
            return;
        }

        if (! auth()->user()?->can('quotes.approve_discount')) {
            Notification::make()
                ->title('Discountul necesită aprobare')
                ->body('Discountul aplicat ('.number_format(QuoteService::highestDiscountPercent($items, $discount), 2, ',', '.').'%) depășește pragul de '
                    .number_format((float) QuoteService::maxDiscountPercent(), 2, ',', '.').'%. Reduceți discountul sau cereți unui utilizator cu drept de aprobare să salveze oferta.')
                ->danger()->persistent()->send();

            $this->halt();
        }

        $this->discountApproved = true;
    }

    protected function auditDiscountApproval(): void
    {
        if ($this->discountApproved) {
            audit('quote.discount_approved', $this->getRecord(), [
                'highest_discount_percent' => QuoteService::highestDiscountPercent($this->getRecord()->items()->get(), $this->getRecord()->discount_total),
                'threshold' => QuoteService::maxDiscountPercent(),
            ]);
        }
    }
}
