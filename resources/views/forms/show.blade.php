@php
    $pageTitle = __('forms.pages.'.$formKey.'.title') !== 'forms.pages.'.$formKey.'.title' ? __('forms.pages.'.$formKey.'.title') : $schema->name;
    $pageDescription = __('forms.pages.'.$formKey.'.description') !== 'forms.pages.'.$formKey.'.description' ? __('forms.pages.'.$formKey.'.description') : $schema->description;
@endphp
<x-site.layout :title="$pageTitle" :description="$pageDescription" body-class="pg-page-form" :breadcrumbs="[['label' => $pageTitle, 'url' => url()->current()]]">
    <section class="pg-section pg-form-page">
        <div class="pg-container pg-form-page__inner">
            <header class="pg-form-page__head">
                @if ($schema->setting('pill'))
                    <p class="pg-form-page__pill">{{ $schema->setting('pill') }}</p>
                @endif
                <h1 class="pg-h1 pg-form-page__title">{{ $schema->name }}</h1>
                @if ($schema->description)
                    <p class="pg-lead">{{ $schema->description }}</p>
                @endif
            </header>
            @include('forms.partials.form', ['form' => $formKey, 'heading' => false, 'service' => request()->query('serviciu')])
        </div>
    </section>
</x-site.layout>
