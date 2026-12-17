<?php

namespace App\Services\Portal;

use App\Models\Appointment;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;

/**
 * Customer-facing wording for internal states. Pipeline stages are mapped to friendly labels:
 * settings('portal.stage_labels') [stage key => label] overrides lang/ro/portal.php `stages`; a stage without a
 * mapping (custom stages added by an administrator) shows the neutral "În lucru". Internal notes, internal stage
 * names, assignees and loss reasons are never exposed.
 */
class PortalStatus
{
    public function stageLabel(?PipelineStage $stage): string
    {
        if (! $stage) {
            return __('portal.stages.new');
        }

        $custom = settings('portal.stage_labels');

        if (is_array($custom) && filled($custom[$stage->key] ?? null)) {
            return (string) $custom[$stage->key];
        }

        $key = 'portal.stages.'.$stage->key;
        $label = __($key);

        if ($label !== $key) {
            return (string) $label;
        }

        return $stage->is_won ? __('portal.stages.won') : ($stage->is_lost ? __('portal.stages.lost') : __('portal.stages.default'));
    }

    public function stageTone(?PipelineStage $stage): string
    {
        return match (true) {
            $stage?->is_won => 'success',
            $stage?->is_lost => 'muted',
            default => 'info',
        };
    }

    /** Request number the customer knows: the form submission reference (PG-C-…), else the lead reference. */
    public function reference(Lead $lead): string
    {
        return $lead->formSubmissions->sortBy('id')->first()?->reference ?: $lead->reference;
    }

    /**
     * Customer-visible events of a request, newest first.
     *
     * @return Collection<int, array{at: \Illuminate\Support\Carbon, label: string}>
     */
    public function timeline(Lead $lead): Collection
    {
        $events = collect([['at' => $lead->created_at, 'label' => __('portal.timeline.created')]]);

        $previous = null;

        foreach ($lead->stageChanges()->with('toStage')->orderBy('id')->get() as $change) {
            $label = $this->stageLabel($change->toStage);

            if ($label !== $previous && $change->created_at) { // several internal stages may share one customer label
                $events->push(['at' => $change->created_at, 'label' => __('portal.timeline.status', ['status' => $label])]);
            }

            $previous = $label;
        }

        foreach ($lead->quotes as $quote) {
            /** @var Quote $quote */
            foreach (['sent_at' => 'quote_sent', 'accepted_at' => 'quote_accepted', 'rejected_at' => 'quote_rejected'] as $column => $key) {
                if ($quote->{$column} && in_array($quote->status, PortalDocuments::VISIBLE_QUOTE_STATUSES, true)) {
                    $events->push(['at' => $quote->{$column}, 'label' => __('portal.timeline.'.$key, ['number' => $quote->number])]);
                }
            }
        }

        foreach ($lead->appointments as $appointment) {
            /** @var Appointment $appointment */
            if ($appointment->created_at) {
                $events->push(['at' => $appointment->created_at, 'label' => __('portal.timeline.appointment', ['date' => $appointment->starts_at?->format('d.m.Y')])]);
            }
        }

        foreach ($lead->workOrders as $workOrder) {
            /** @var WorkOrder $workOrder */
            foreach ($workOrder->statusChanges()->orderBy('id')->get() as $change) {
                if ($change->created_at && ($status = \App\Enums\WorkOrderStatus::tryFrom((string) $change->to_status))) {
                    $events->push(['at' => $change->created_at, 'label' => __('portal.timeline.work_order', ['number' => $workOrder->number, 'status' => $status->label()])]);
                }
            }
        }

        return $events->filter(fn (array $e) => $e['at'] !== null)->sortByDesc(fn (array $e) => $e['at']->getTimestamp())->values();
    }
}
