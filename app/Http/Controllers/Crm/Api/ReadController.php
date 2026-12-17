<?php

namespace App\Http\Controllers\Crm\Api;

use App\Enums\ClaimStatus;
use App\Enums\QuoteStatus;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Read-only endpoints: customers, vehicles, quotes, claims.
 */
class ReadController extends ApiController
{
    public function customers(Request $request): JsonResponse
    {
        $this->ability($request, 'customers.view');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        $page = Customer::query()->whereNull('anonymized_at')
            ->when($filters['q'] ?? null, function (Builder $q, string $term): void {
                $like = $this->like($term);
                $q->where(fn (Builder $w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhere('company_name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('cui', 'like', $like));
            })
            ->orderByDesc('id')->paginate($this->perPage($request))
            ->through(fn (Customer $customer): array => Transform::customer($customer));

        return response()->json($page);
    }

    public function customer(Request $request, Customer $customer): JsonResponse
    {
        $this->ability($request, 'customers.view');

        return response()->json(['data' => Transform::customer($customer)]);
    }

    public function vehicles(Request $request): JsonResponse
    {
        $this->ability($request, 'vehicles.view');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'customer_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Vehicle::query()
            ->when($filters['customer_id'] ?? null, fn (Builder $q, $id) => $q->where('customer_id', (int) $id))
            ->when($filters['q'] ?? null, function (Builder $q, string $term): void {
                $like = $this->like($term);
                $plate = $this->like(Vehicle::normalizePlate($term) ?? $term);
                $q->where(fn (Builder $w) => $w->where('plate', 'like', $plate)->orWhere('vin', 'like', $plate)
                    ->orWhere('make', 'like', $like)->orWhere('model', 'like', $like));
            })
            ->orderByDesc('id')->paginate($this->perPage($request))
            ->through(fn (Vehicle $vehicle): array => Transform::vehicle($vehicle));

        return response()->json($page);
    }

    public function vehicle(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->ability($request, 'vehicles.view');

        return response()->json(['data' => Transform::vehicle($vehicle)]);
    }

    public function quotes(Request $request): JsonResponse
    {
        $this->ability($request, 'quotes.view');
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(QuoteStatus::values())], 'customer_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Quote::query()
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn (Builder $q, $id) => $q->where('customer_id', (int) $id))
            ->orderByDesc('id')->paginate($this->perPage($request))
            ->through(fn (Quote $quote): array => Transform::quote($quote));

        return response()->json($page);
    }

    public function quote(Request $request, Quote $quote): JsonResponse
    {
        $this->ability($request, 'quotes.view');

        return response()->json(['data' => Transform::quote($quote->load('items'), withItems: true)]);
    }

    public function claims(Request $request): JsonResponse
    {
        $this->ability($request, 'claims.view');
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(ClaimStatus::values())], 'customer_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Claim::query()->with('insurer')
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn (Builder $q, $id) => $q->where('customer_id', (int) $id))
            ->orderByDesc('id')->paginate($this->perPage($request))
            ->through(fn (Claim $claim): array => Transform::claim($claim));

        return response()->json($page);
    }

    public function claim(Request $request, Claim $claim): JsonResponse
    {
        $this->ability($request, 'claims.view');

        return response()->json(['data' => Transform::claim($claim->load('insurer'), withDocuments: true)]);
    }
}
