<?php

namespace App\Filament\Resources\Crm\WorkOrders\Pages;

use App\Models\WorkOrderItem;
use App\Services\Crm\WorkOrderService;

trait SyncsWorkOrder
{
    /** Stamps who / when for ticked items, clears it for unticked ones and recomputes the costs. */
    protected function syncWorkOrder(): void
    {
        $workOrder = $this->getRecord();

        $workOrder->items()->get()->each(function (WorkOrderItem $item): void {
            if ($item->is_done && $item->done_at === null) {
                $item->markDone(auth()->user());
            } elseif (! $item->is_done && $item->done_at !== null) {
                $item->forceFill(['done_by' => null, 'done_at' => null])->save();
            }
        });

        app(WorkOrderService::class)->recalculateCosts($workOrder);
    }
}
