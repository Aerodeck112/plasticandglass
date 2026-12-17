<?php

namespace App\Services\Crm;

use App\Enums\LineItemType;
use App\Models\WorkOrder;
use App\Support\Money;

class WorkOrderService
{
    public function __construct(protected PdfRenderer $pdf) {}

    /**
     * labor_cost = labour + service lines, materials_cost = material + other lines (quantity × unit price, VAT-exclusive).
     */
    public function recalculateCosts(WorkOrder $workOrder): WorkOrder
    {
        $labor = '0.00';
        $materials = '0.00';

        foreach ($workOrder->items()->get() as $item) {
            if (in_array($item->type, [LineItemType::Labor, LineItemType::Service], true)) {
                $labor = Money::add($labor, $item->line_price);
            } else {
                $materials = Money::add($materials, $item->line_price);
            }
        }

        $workOrder->forceFill([
            'labor_cost' => $labor,
            'materials_cost' => $materials,
            'total_cost' => Money::add($labor, $materials),
        ])->save();

        return $workOrder;
    }

    public function pdf(WorkOrder $workOrder): string
    {
        $workOrder->loadMissing(['customer', 'vehicle', 'assignee', 'department', 'quote']);

        return $this->pdf->render('pdf.work-order', [
            'workOrder' => $workOrder,
            'items' => $workOrder->items()->get(),
            'company' => PdfRenderer::company(),
        ]);
    }
}
