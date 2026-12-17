{{-- Portal shell: minimal site layout + portal navigation. Children: @extends('portal.layout') + @section('content'). --}}
<x-site.layout-minimal :title="trim($__env->yieldContent('title')) ?: __('portal.title')" body-class="pg-portal-body">
    <x-slot:head>
        @vite(['resources/css/entries/portal.css', 'resources/js/entries/portal.js'])
    </x-slot:head>
    <div class="pg-portal pg-container">
        @isset($portalCustomer)
            <nav class="pg-portal__nav" aria-label="{{ __('portal.nav.label') }}">
                <ul>
                    @foreach ([
                        'portal.dashboard' => 'dashboard',
                        'portal.appointments.index' => 'appointments',
                        'portal.messages.index' => 'messages',
                        'portal.documents.index' => 'documents',
                        'portal.privacy.index' => 'privacy',
                    ] as $routeName => $key)
                        <li><a href="{{ route($routeName) }}" @if (request()->routeIs($routeName)) aria-current="page" @endif>{{ __('portal.nav.'.$key) }}</a></li>
                    @endforeach
                    <li class="pg-portal__logout">
                        <form method="post" action="{{ route('portal.logout') }}">
                            @csrf
                            <button type="submit" class="pg-btn pg-btn--ghost pg-btn--sm">{{ __('portal.nav.logout') }}</button>
                        </form>
                    </li>
                </ul>
            </nav>
        @endisset

        @if (session('portal.success'))
            <div class="pg-alert pg-alert--success" role="status">{{ session('portal.success') }}</div>
        @endif
        @if (session('portal.notice') || session('portal.none'))
            <div class="pg-alert pg-alert--warning" role="status">{{ session('portal.notice') ?: session('portal.none') }}</div>
        @endif
        @if ($errors->any())
            <div class="pg-alert pg-alert--danger" role="alert">
                <ul class="pg-portal__errors">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </div>
</x-site.layout-minimal>
