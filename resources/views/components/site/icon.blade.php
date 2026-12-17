@props(['name' => null])
<svg {{ $attributes->class('pg-icon') }} aria-hidden="true" focusable="false"><use href="{{ \App\View\Site\Icons::url() }}#{{ \App\View\Site\Icons::resolve($name) }}"/></svg>
