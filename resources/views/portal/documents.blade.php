@extends('portal.layout')
@section('title', __('portal.documents.heading'))
@section('content')
    <h1 class="pg-h2">{{ __('portal.documents.heading') }}</h1>
    @if ($quotes->isNotEmpty() && class_exists(\App\Services\Crm\QuoteService::class))
        <h2 class="pg-h4">{{ __('portal.documents.quotes') }}</h2>
        <ul class="pg-portal__list">
            @foreach ($quotes as $quote)
                <li><a href="{{ route('portal.quotes.pdf', ['quote' => $quote->id]) }}">{{ $quote->number }}</a> – {{ $quote->status->label() }}</li>
            @endforeach
        </ul>
    @endif
    <h2 class="pg-h4">{{ __('portal.documents.files') }}</h2>
    @include('portal.partials.files', ['files' => $documents, 'empty' => __('portal.documents.empty')])
@endsection
