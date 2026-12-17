<?php

namespace App\Http\Controllers\Portal;

use App\Models\WorkOrder;
use App\Services\Portal\PortalDocuments;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Work order status for the customer: status, estimated completion, customer-visible notes and flagged photos only. */
class WorkOrderController extends PortalController
{
    public function show(Request $request, int $workOrder, PortalDocuments $documents): View
    {
        $customer = $this->customer($request);
        $workOrder = WorkOrder::query()->where('customer_id', $customer->getKey())->whereKey($workOrder)->with('vehicle')->firstOrFail();

        return view('portal.work-order', [
            'workOrder' => $workOrder,
            'documents' => $documents->for($customer, $workOrder),
            'history' => $workOrder->statusChanges()->orderByDesc('id')->get(['to_status', 'created_at']),
        ]);
    }
}
