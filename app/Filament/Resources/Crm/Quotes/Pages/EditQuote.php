<?php

namespace App\Filament\Resources\Crm\Quotes\Pages;

use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Services\Crm\QuoteService;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditQuote extends EditRecord
{
    use ChecksDiscountApproval;

    protected static string $resource = QuoteResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    public function getSubheading(): ?string
    {
        return $this->getRecord()->sent_at
            ? 'Oferta a fost deja trimisă: salvarea creează o versiune nouă (v'.((int) $this->getRecord()->version + 1).') care se păstrează în istoric.'
            : null;
    }

    protected function beforeSave(): void
    {
        $this->guardDiscount();
    }

    protected function afterSave(): void
    {
        app(QuoteService::class)->afterEdit($this->getRecord(), auth()->user());
        $this->auditDiscountApproval();
    }

    protected function getRedirectUrl(): ?string
    {
        return QuoteResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    public function getRelationManagers(): array
    {
        return [];
    }
}
