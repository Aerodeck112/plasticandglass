@extends('portal.layout')
@section('title', __('portal.messages.heading'))
@section('content')
    <h1 class="pg-h2">{{ __('portal.messages.heading') }}</h1>
    <ol class="pg-portal__thread">
        @forelse ($messages as $message)
            @php $mine = $message->direction === \App\Enums\CommunicationDirection::In; @endphp
            <li @class(['pg-portal__msg', 'pg-portal__msg--mine' => $mine])>
                <p class="pg-portal__msg-meta"><strong>{{ $mine ? __('portal.messages.you') : __('portal.messages.staff') }}</strong> · <time datetime="{{ $message->occurred_at?->toIso8601String() }}">{{ $message->occurred_at?->format('d.m.Y H:i') }}</time></p>
                <p class="pg-portal__prose">{{ $message->body }}</p>
            </li>
        @empty
            <li class="pg-hint">{{ __('portal.messages.empty') }}</li>
        @endforelse
    </ol>
    <form class="pg-portal__form" method="post" action="{{ route('portal.messages.store') }}">
        @csrf
        @if ($leads->isNotEmpty())
            <div class="pg-field">
                <label class="pg-label" for="msg-lead">{{ __('portal.messages.about_label') }}</label>
                <select class="pg-select" id="msg-lead" name="lead">
                    <option value="">{{ __('portal.messages.about_none') }}</option>
                    @foreach ($leads as $lead)
                        <option value="{{ $lead->id }}" @selected((string) old('lead', request()->query('solicitare')) === (string) $lead->id)>{{ $lead->formSubmissions->sortBy('id')->first()?->reference ?: $lead->reference }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="pg-field">
            <label class="pg-label" for="msg-body">{{ __('portal.messages.body_label') }} <span class="pg-label__req" aria-hidden="true">*</span></label>
            <textarea class="pg-textarea" id="msg-body" name="body" required maxlength="3000" rows="4">{{ old('body') }}</textarea>
        </div>
        <button type="submit" class="pg-btn">{{ __('portal.messages.send') }}</button>
    </form>
@endsection
