<?php

namespace App\Support\Concerns;

use App\Models\Task;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Tasks attached to the record.
 */
trait HasTasks
{
    /**
     * @return MorphMany<Task, $this>
     */
    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'taskable');
    }
}
