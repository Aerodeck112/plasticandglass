<?php

namespace App\Filament\Resources\Crm\Claims\Pages;

use App\Filament\Resources\Crm\Claims\ClaimResource;
use Filament\Notifications\Notification;

/**
 * Duplicate detection on create / edit: saving is halted with a warning (links to the possible duplicates)
 * until the user explicitly ticks the confirmation checkbox.
 */
trait ChecksDuplicates
{
    /** HTML list of the possible duplicates; non-empty = the confirmation section is shown. */
    public ?string $duplicateHtml = null;

    protected function guardDuplicates(?int $exceptId = null): void
    {
        $duplicates = ClaimResource::duplicatesFor((array) $this->data, $exceptId);

        if ($duplicates->isEmpty()) {
            $this->duplicateHtml = null;

            return;
        }

        if (($this->data['confirm_duplicate'] ?? false) && $this->duplicateHtml !== null) {
            $this->confirmedDuplicateIds = $duplicates->modelKeys();

            return;
        }

        $this->duplicateHtml = ClaimResource::duplicatesHtml($duplicates);

        Notification::make()->title('Posibil dosar duplicat')
            ->body(($duplicates->count() === 1 ? 'A fost găsit un dosar asemănător' : 'Au fost găsite '.$duplicates->count().' dosare asemănătoare').'. Verificați lista din partea de sus a formularului și confirmați explicit pentru a salva.')
            ->warning()->persistent()->send();

        $this->halt();
    }

    /** @var array<int, int> */
    protected array $confirmedDuplicateIds = [];

    protected function auditDuplicateOverride(): void
    {
        if ($this->confirmedDuplicateIds !== []) {
            audit('claim.duplicate_override', $this->getRecord(), ['possible_duplicates' => $this->confirmedDuplicateIds]);
        }
    }
}
