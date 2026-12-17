<?php

namespace App\Filament\Resources\Growth\Prospects\Pages;

use App\Filament\Resources\Growth\Prospects\ProspectResource;
use App\Models\Prospect;
use App\Services\Prospecting\Extraction\EmailClassifier;
use App\Services\Prospecting\IndustryCatalog;
use App\Services\Prospecting\ProspectCandidate;
use App\Services\Prospecting\ProspectDeduplicator;
use App\Services\Prospecting\ProspectScorer;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateProspect extends CreateRecord
{
    protected static string $resource = ProspectResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $duplicate = app(ProspectDeduplicator::class)->findDuplicate(new ProspectCandidate($data, 'manual'));

        if ($duplicate) {
            throw ValidationException::withMessages([
                'data.company_name' => $duplicate['type'] === 'customer'
                    ? 'Compania există deja ca și client (#'.$duplicate['id'].').'
                    : 'Compania există deja în lista de prospecte (#'.$duplicate['id'].').',
            ]);
        }

        $sourceUrl = ($data['source_url'] ?? null) ?: ($data['website'] ?? null);

        if (blank($data['industry_category'] ?? null) && filled($data['industry'] ?? null)) {
            $data['industry_category'] = IndustryCatalog::classify((string) $data['industry'])['category'] ?? null;
        }

        return [
            'source_key' => 'manual',
            'source_url' => $sourceUrl,
            'data_verified_at' => now(),
            'contact_eligibility' => app(EmailClassifier::class)->eligibilityFor($data['general_email'] ?? null),
            'evidence' => [[
                'type' => 'source',
                'label' => (string) __('growth.evidence.source'),
                'value' => 'Introdus manual de '.(auth()->user()?->name ?? '–'),
                'source_url' => $sourceUrl,
                'verified_at' => now()->toIso8601String(),
                'origin' => 'manual',
            ]],
        ] + $data;
    }

    protected function afterCreate(): void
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
