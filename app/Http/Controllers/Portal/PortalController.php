<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Lead;
use Illuminate\Http\Request;

/**
 * Base for portal controllers. Every lookup goes through the authenticated customer – a record of somebody else
 * answers 404, exactly like a record that does not exist.
 */
abstract class PortalController extends Controller
{
    protected function customer(Request $request): Customer
    {
        $customer = $request->attributes->get('portal_customer');

        abort_unless($customer instanceof Customer, 401);

        return $customer;
    }

    protected function lead(Request $request, int|string $id): Lead
    {
        return Lead::query()->where('customer_id', $this->customer($request)->getKey())->whereKey((int) $id)->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'required' => __('portal.validation.required'),
            'max' => __('portal.validation.max'),
            'accepted' => __('portal.validation.accepted'),
            'email' => __('portal.validation.email'),
            'in' => __('portal.validation.invalid'),
            'date' => __('portal.validation.invalid'),
            'after' => __('portal.validation.date_future'),
            'string' => __('portal.validation.invalid'),
            'integer' => __('portal.validation.invalid'),
            'array' => __('portal.validation.invalid'),
            'file' => __('portal.validation.invalid'),
        ];
    }
}
