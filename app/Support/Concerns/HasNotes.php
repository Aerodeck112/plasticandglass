<?php

namespace App\Support\Concerns;

use App\Models\Note;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Free-form internal notes. Named crmNotes() because several tables also have a plain `notes` text column.
 */
trait HasNotes
{
    /**
     * @return MorphMany<Note, $this>
     */
    public function crmNotes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }
}
