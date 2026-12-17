<?php

namespace App\Filament\Resources\Crm\Quotes\Pages;

use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Services\Crm\QuoteService;
use Filament\Resources\Pages\CreateRecord;

class CreateQuote extends CreateRecord
{
    use ChecksDiscountApproval;

    protected static string $resource = QuoteResource::class;

    protected function beforeCreate(): void
    {
        $this->guardDiscount();
    }

    protected function afterCreate(): void
    {
        app(QuoteService::class)->recalculate($this->getRecord());
        $this->auditDiscountApproval();
    }

    protected function getRedirectUrl(): string
    {
        return QuoteResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
