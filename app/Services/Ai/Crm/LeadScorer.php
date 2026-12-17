<?php

namespace App\Services\Ai\Crm;

use App\Enums\Priority;
use App\Models\Lead;
use Illuminate\Support\Collection;

/**
 * Deterministic priority score for open leads (0–100) with a human-readable explanation.
 * Computed by code; the model only narrates it.
 */
class LeadScorer
{
    /**
     * @param  Collection<int, Lead>  $leads
     * @return Collection<int, array{lead: Lead, score: int, reasons: array<int, string>}>
     */
    public function rank(Collection $leads): Collection
    {
        $maxValue = (float) $leads->max(fn (Lead $lead) => (float) $lead->estimated_value);

        return $leads
            ->map(fn (Lead $lead): array => $this->score($lead, $maxValue))
            ->sortByDesc('score')
            ->values();
    }

    /**
     * @return array{lead: Lead, score: int, reasons: array<int, string>}
     */
    public function score(Lead $lead, float $maxValue = 0.0): array
    {
        $score = 0;
        $reasons = [];

        $age = $lead->created_at ? (int) $lead->created_at->diffInDays(now()) : 0;
        $agePoints = min(25, $age * 2);
        $score += $agePoints;

        if ($age >= 1) {
            $reasons[] = __('ai.crm.score.age', ['days' => $age, 'points' => $agePoints]);
        }

        if ($lead->contacted_at === null) {
            $score += 30;
            $reasons[] = __('ai.crm.score.uncontacted', ['points' => 30]);
        }

        $priorityPoints = match ($lead->priority) {
            Priority::Urgent => 25,
            Priority::High => 15,
            Priority::Normal => 5,
            default => 0,
        };
        $score += $priorityPoints;

        if ($priorityPoints >= 15) {
            $reasons[] = __('ai.crm.score.priority', ['priority' => $lead->priority->label(), 'points' => $priorityPoints]);
        }

        $value = (float) $lead->estimated_value;

        if ($value > 0 && $maxValue > 0) {
            $valuePoints = (int) round(15 * $value / $maxValue);
            $score += $valuePoints;

            if ($valuePoints > 0) {
                $reasons[] = __('ai.crm.score.value', ['points' => $valuePoints]);
            }
        }

        if ($lead->due_at !== null && $lead->due_at->isPast()) {
            $score += 5;
            $reasons[] = __('ai.crm.score.overdue', ['points' => 5]);
        }

        return ['lead' => $lead, 'score' => min(100, $score), 'reasons' => $reasons];
    }
}
