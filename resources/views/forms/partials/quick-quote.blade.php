{{-- Short homepage quote form: @include('forms.partials.quick-quote') --}}
@include('forms.partials.form', ['form' => \App\Services\Forms\FormCatalog::QUICK_QUOTE, 'heading' => $heading ?? false, 'compact' => true, 'id' => $id ?? null])
