@extends('portal.layout')
@section('title', __('portal.request.title', ['reference' => $status->reference($lead)]))
@section('content')
    <p><a class="pg-btn pg-btn--quiet" href="{{ route('portal.dashboard') }}">← {{ __('portal.request.back') }}</a></p>
    <header class="pg-portal__head">
        <h1 class="pg-h2">{{ __('portal.request.title', ['reference' => $status->reference($lead)]) }}</h1>
        <span class="pg-portal__badge pg-portal__badge--{{ $status->stageTone($lead->stage) }}">{{ $status->stageLabel($lead->stage) }}</span>
    </header>

    <dl class="pg-portal__facts">
        <div><dt>{{ __('portal.request.received') }}</dt><dd>{{ $lead->created_at?->format('d.m.Y H:i') }}</dd></div>
        @if ($lead->vehicle)<div><dt>{{ __('portal.request.vehicle') }}</dt><dd>{{ $lead->vehicle->label }}</dd></div>@endif
        @if ($lead->service)<div><dt>{{ __('portal.request.service') }}</dt><dd>{{ $lead->service->short_title ?: $lead->service->title }}</dd></div>@endif
    </dl>

    @if ($lead->quotes->isNotEmpty())
        <section aria-labelledby="request-quotes">
            <h2 class="pg-h4" id="request-quotes">{{ __('portal.request.quotes') }}</h2>
            <ul class="pg-portal__list">
                @foreach ($lead->quotes as $quote)
                    <li><a href="{{ route('portal.quotes.show', ['quote' => $quote->id]) }}">{{ $quote->number }}</a> – {{ $quote->isExpired() ? \App\Enums\QuoteStatus::Expired->label() : $quote->status->label() }} – {{ \App\Support\Money::format($quote->total, $quote->currency) }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($lead->workOrders->isNotEmpty())
        <section aria-labelledby="request-work-orders">
            <h2 class="pg-h4" id="request-work-orders">{{ __('portal.request.work_orders') }}</h2>
            <ul class="pg-portal__list">
                @foreach ($lead->workOrders as $workOrder)
                    <li><a href="{{ route('portal.work-orders.show', ['workOrder' => $workOrder->id]) }}">{{ $workOrder->number }}</a> – {{ $workOrder->status->label() }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section aria-labelledby="request-timeline">
        <h2 class="pg-h4" id="request-timeline">{{ __('portal.request.timeline') }}</h2>
        <ol class="pg-portal__timeline">
            @foreach ($timeline as $event)
                <li><time datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->format('d.m.Y H:i') }}</time> {{ $event['label'] }}</li>
            @endforeach
        </ol>
    </section>

    <section aria-labelledby="request-documents">
        <h2 class="pg-h4" id="request-documents">{{ __('portal.request.documents') }}</h2>
        @include('portal.partials.files', ['files' => $documents, 'empty' => __('portal.request.no_documents')])

        @if ($canUpload)
            <form class="pg-portal__form" method="post" action="{{ route('portal.requests.upload', ['lead' => $lead->id]) }}" enctype="multipart/form-data" data-portal-upload>
                @csrf
                <div class="pg-field">
                    <label class="pg-label" for="portal-files">{{ __('portal.request.upload_title') }}</label>
                    <input class="pg-input" type="file" id="portal-files" name="files[]" multiple required accept="image/*,application/pdf" aria-describedby="portal-files-hint">
                    <p class="pg-hint" id="portal-files-hint">{{ __('portal.request.upload_help', ['max' => \App\Http\Controllers\Portal\RequestController::MAX_FILES_PER_UPLOAD]) }}</p>
                    <p class="pg-hint" data-portal-upload-status aria-live="polite"></p>
                </div>
                <button type="submit" class="pg-btn">{{ __('portal.request.upload_button') }}</button>
            </form>
        @else
            <p class="pg-hint">{{ __('portal.request.closed') }}</p>
        @endif
    </section>

    <p><a class="pg-btn pg-btn--ghost" href="{{ route('portal.messages.index', ['solicitare' => $lead->id]) }}">{{ __('portal.request.message_link') }}</a></p>
@endsection
