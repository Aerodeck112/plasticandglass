<?php

namespace App\Support\Concerns;

use App\Models\Communication;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Communication log entries (emails, calls, SMS …) about the record.
 */
trait HasCommunications
{
    /**
     * @return MorphMany<Communication, $this>
     */
    public function communications(): MorphMany
    {
        return $this->morphMany(Communication::class, 'related');
    }
}
