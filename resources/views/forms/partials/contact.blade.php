{{-- Advanced contact form (used on /contact): @include('forms.partials.contact') --}}
@include('forms.partials.form', ['form' => \App\Services\Forms\FormCatalog::CONTACT, 'heading' => $heading ?? false, 'id' => $id ?? null])
