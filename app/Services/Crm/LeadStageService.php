<?php

namespace App\Services\Crm;

use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\User;
use DomainException;

/**
 * Moves a lead through the pipeline (always through Lead::moveToStage so the history is recorded).
 * Moving to a "lost" stage requires a reason.
 */
class LeadStageService
{
    public function move(Lead $lead, PipelineStage|int $stage, ?User $by = null, ?string $lostReason = null): bool
    {
        $stage = $stage instanceof PipelineStage ? $stage : PipelineStage::query()->findOrFail($stage);

        if ($stage->is_lost && blank($lostReason) && (int) $lead->pipeline_stage_id !== (int) $stage->getKey()) {
            throw new DomainException('Motivul pierderii este obligatoriu.');
        }

        $change = $lead->moveToStage($stage, $by);

        if ($change === null) {
            return false;
        }

        $lead->forceFill(['lost_reason' => $stage->is_lost ? mb_substr((string) $lostReason, 0, 500) : null])->save();

        return true;
    }
}
