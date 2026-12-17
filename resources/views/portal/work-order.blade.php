@extends('portal.layout')
@section('title', __('portal.work_order.title', ['number' => $workOrder->number]))
@section('content')
    <p><a class="pg-btn pg-btn--quiet" href="{{ route('portal.dashboard') }}">← {{ __('portal.request.back') }}</a></p>
    <header class="pg-portal__head">
        <h1 class="pg-h2">{{ __('portal.work_order.title', ['number' => $workOrder->number]) }}</h1>
        <span class="pg-portal__badge">{{ $workOrder->status->label() }}</span>
    </header>
    <dl class="pg-portal__facts">
        @if ($workOrder->vehicle)<div><dt>{{ __('portal.request.vehicle') }}</dt><dd>{{ $workOrder->vehicle->label }}</dd></div>@endif
        @if ($workOrder->estimated_completion_at && ! $workOrder->completed_at)
            <div><dt>{{ __('portal.work_order.estimated') }}</dt><dd>{{ $workOrder->estimated_completion_at->format('d.m.Y') }}</dd></div>
        @endif
    </dl>
    @if (filled($workOrder->customer_visible_notes))
        <section aria-labelledby="wo-notes">
            <h2 class="pg-h4" id="wo-notes">{{ __('portal.work_order.notes') }}</h2>
            <p class="pg-portal__prose">{{ $workOrder->customer_visible_notes }}</p>
        </section>
    @endif
    <section aria-labelledby="wo-photos">
        <h2 class="pg-h4" id="wo-photos">{{ __('portal.work_order.photos') }}</h2>
        @include('portal.partials.files', ['files' => $documents, 'empty' => __('portal.work_order.no_photos')])
    </section>
    @if ($history->isNotEmpty())
        <section aria-labelledby="wo-history">
            <h2 class="pg-h4" id="wo-history">{{ __('portal.work_order.history') }}</h2>
            <ol class="pg-portal__timeline">
                @foreach ($history as $change)
                    <li><time datetime="{{ $change->created_at?->toIso8601String() }}">{{ $change->created_at?->format('d.m.Y H:i') }}</time> {{ \App\Enums\WorkOrderStatus::tryFrom((string) $change->to_status)?->label() }}</li>
                @endforeach
            </ol>
        </section>
    @endif
@endsection
