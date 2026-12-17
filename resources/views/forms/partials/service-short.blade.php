{{-- Short per-service contact form (replaces the legacy "contact-scurt-servicii"): @include('forms.partials.service-short', ['service' => $service->slug]) --}}
@include('forms.partials.form', ['form' => \App\Services\Forms\FormCatalog::SERVICE_SHORT, 'service' => $service ?? null, 'heading' => $heading ?? true, 'compact' => true, 'id' => $id ?? null])
