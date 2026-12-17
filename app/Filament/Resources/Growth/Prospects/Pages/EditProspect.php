<?php

namespace App\Filament\Resources\Growth\Prospects\Pages;

use App\Enums\ContactEligibility;
use App\Filament\Resources\Growth\Prospects\ProspectResource;
use App\Models\EmailSuppression;
use App\Models\Prospect;
use App\Services\Prospecting\Extraction\EmailClassifier;
use App\Services\Prospecting\IndustryCatalog;
use App\Services\Prospecting\ProspectScorer;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditProspect extends EditRecord
{
    protected static string $resource = ProspectResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Prospect $prospect */
        $prospect = $this->getRecord();
        $email = $data['general_email'] ?? null;

        // "Blocked" (do not contact / suppressed) is never lifted by editing the record.
        if ($prospect->contact_eligibility !== ContactEligibility::Blocked) {
            $data['contact_eligibility'] = filled($email) && EmailSuppression::isSuppressed($email)
                ? ContactEligibility::Blocked
                : app(EmailClassifier::class)->eligibilityFor($email);
        }

        if (blank($data['industry_category'] ?? null) && filled($data['industry'] ?? null)) {
            $data['industry_category'] = IndustryCatalog::classify((string) $data['industry'])['category'] ?? null;
        }

        $data['domain'] = Prospect::domainFromUrl($data['website'] ?? null);

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Prospect $prospect */
        $prospect = $this->getRecord();

        app(ProspectScorer::class)->apply($prospect);
    }

    protected function getRedirectUrl(): string
    {
        return ProspectResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
