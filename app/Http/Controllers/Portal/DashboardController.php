<?php

namespace App\Http\Controllers\Portal;

use App\Models\Appointment;
use App\Models\WorkOrder;
use App\Services\Portal\PortalDocuments;
use App\Services\Portal\PortalStatus;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends PortalController
{
    public function __invoke(Request $request, PortalStatus $status, PortalDocuments $documents): View
    {
        $customer = $this->customer($request);

        return view('portal.dashboard', [
            'customer' => $customer,
            'status' => $status,
            'leads' => $customer->leads()->with(['stage', 'vehicle', 'service', 'formSubmissions'])->latest('id')->limit(50)->get(),
            'quotes' => $documents->quotes($customer)->latest('id')->limit(20)->get(),
            'workOrders' => WorkOrder::query()->where('customer_id', $customer->getKey())->with('vehicle')->latest('id')->limit(20)->get(),
            'appointments' => Appointment::query()->where('customer_id', $customer->getKey())->upcoming()->limit(10)->get(),
        ]);
    }
}
