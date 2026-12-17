<?php

namespace App\Services\Forms;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Duplicate handling for the quote form (legacy rule: "Dacă există deja în sistem, formularul nu se va trimite").
 *
 * - `forms.block_duplicate_plate` (default TRUE – owner decision, December 2026): the quote form is refused when an
 *   OPEN lead (not closed / won / lost, not deleted) created in the last `forms.duplicate_window_days` (default 30)
 *   already exists for the same normalised number plate. Closed leads never block a returning customer.
 * - Independently of the switch, every accepted lead is flagged "posibil duplicat" when another lead with the same
 *   plate, VIN or e-mail was created inside the window (see LeadIntakeService).
 */
class DuplicateGuard
{
    public function blockingEnabled(FormSchema $schema): bool
    {
        return (bool) $schema->setting('duplicate_check', false) && (bool) settings('forms.block_duplicate_plate', true);
    }

    public function windowDays(): int
    {
        return max(1, (int) settings('forms.duplicate_window_days', 30));
    }

    /** Open lead that blocks a new quote request for this plate, if any. */
    public function blockingLead(?string $plate): ?Lead
    {
        $plate = Normalizer::plate($plate);

        if (! Normalizer::isPlausiblePlate($plate)) {
            return null;
        }

        return Lead::query()
            ->open()
            ->where('created_at', '>=', now()->subDays($this->windowDays()))
            ->whereHas('stage', fn (Builder $q) => $q->where('is_won', false)->where('is_lost', false))
            ->whereHas('vehicle', fn (Builder $q) => $q->where('plate', $plate))
            ->latest('id')
            ->first();
    }

    /**
     * Recent leads (open or closed) that look like the same request.
     *
     * @return Collection<int, Lead>
     */
    public function similarLeads(?string $plate, ?string $vin, ?string $email, ?int $exceptLeadId = null): Collection
    {
        $plate = Normalizer::plate($plate);
        $vin = Normalizer::vin($vin);
        $email = filled($email) ? mb_strtolower(trim((string) $email)) : null;

        if (! $plate && ! $vin && ! $email) {
            return collect();
        }

        return Lead::query()
            ->where('created_at', '>=', now()->subDays($this->windowDays()))
            ->when($exceptLeadId, fn (Builder $q) => $q->whereKeyNot($exceptLeadId))
            ->where(function (Builder $q) use ($plate, $vin, $email): void {
                if ($plate) {
                    $q->orWhereHas('vehicle', fn (Builder $v) => $v->where('plate', $plate));
                }

                if ($vin) {
                    $q->orWhereHas('vehicle', fn (Builder $v) => $v->where('vin', $vin));
                }

                if ($email) {
                    $q->orWhere('contact_email', $email);
                }
            })
            ->latest('id')
            ->limit(5)
            ->get();
    }
}
