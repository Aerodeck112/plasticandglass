<?php

namespace App\Http\Controllers\Crm\Api;

use App\Enums\LeadType;
use App\Enums\Priority;
use App\Events\LeadCreated;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Services\Crm\LeadStageService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeadController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $this->ability($request, 'leads.view');

        $filters = $request->validate([
            'stage' => ['nullable', 'string', 'max:64'],
            'type' => ['nullable', Rule::in(LeadType::values())],
            'assigned_to' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'created_from' => ['nullable', 'date'],
            'created_until' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = Lead::query()->with('stage')
            ->when($filters['stage'] ?? null, fn (Builder $q, string $key) => $q->whereHas('stage', fn (Builder $s) => $s->where('key', $key)))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($filters['assigned_to'] ?? null, fn (Builder $q, $id) => $q->where('assigned_to', (int) $id))
            ->when($filters['created_from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['created_until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))
            ->when($filters['q'] ?? null, function (Builder $q, string $term): void {
                $like = $this->like($term);
                $q->where(fn (Builder $w) => $w->where('reference', 'like', $like)->orWhere('title', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)->orWhere('contact_email', 'like', $like)->orWhere('contact_phone', 'like', $like));
            })
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->through(fn (Lead $lead): array => Transform::lead($lead));

        return response()->json($page);
    }

    public function show(Request $request, Lead $lead): JsonResponse
    {
        $this->ability($request, 'leads.view');

        return response()->json(['data' => Transform::lead($lead->load('stage'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ability($request, 'leads.create');

        $data = $request->validate([
            'type' => ['nullable', Rule::in(LeadType::values())],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'contact_name' => ['required', 'string', 'max:255'],
            'contact_email' => ['nullable', 'required_without:contact_phone', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'required_without:contact_email', 'string', 'max:32', 'regex:/^[0-9+().\s-]{6,32}$/'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'priority' => ['nullable', Rule::in(Priority::values())],
            'estimated_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'via_insurance' => ['nullable', 'boolean'],
            'source_detail' => ['nullable', 'string', 'max:255'],
        ]);

        $data = array_filter($data, fn ($v) => $v !== null);
        $type = LeadType::tryFrom($data['type'] ?? '') ?? LeadType::Contact;

        $lead = Lead::query()->create($data + [
            'type' => $type->value,
            'title' => $type->label().' – '.$data['contact_name'],
            'source' => 'api',
        ]);

        LeadCreated::dispatch($lead);

        return response()->json(['data' => Transform::lead($lead->refresh()->load('stage'))], 201);
    }

    public function updateStage(Request $request, Lead $lead, LeadStageService $stages): JsonResponse
    {
        $this->ability($request, 'leads.update');

        $data = $request->validate([
            'stage' => ['required', 'string', 'max:64', Rule::exists('pipeline_stages', 'key')],
            'lost_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $stage = PipelineStage::query()->where('key', $data['stage'])->firstOrFail();

        try {
            $stages->move($lead, $stage, $request->user(), $data['lost_reason'] ?? null);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['lost_reason' => [$e->getMessage()]]], 422);
        }

        return response()->json(['data' => Transform::lead($lead->refresh()->load('stage'))]);
    }
}
