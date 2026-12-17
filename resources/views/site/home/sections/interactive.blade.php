@php $animations = $data['animations']; @endphp
<x-site.section id="interactiv" :title="$title" :subtitle="$subtitle" alt>
    <div class="pg-tabs" data-pg-module="tabs">
        <div class="pg-tabs__list" role="tablist" aria-label="{{ $title }}">
            @foreach ($animations as $key => $service)
                <button class="pg-tabs__tab" type="button" role="tab" id="anim-tab-{{ $key }}" aria-controls="anim-panel-{{ $key }}"
                    aria-selected="{{ $loop->first ? 'true' : 'false' }}" @if (! $loop->first) tabindex="-1" @endif>
                    <x-site.icon :name="$key" />
                    <span>{{ __('site.anim.'.$key.'.tab') }}</span>
                </button>
            @endforeach
        </div>
        @foreach ($animations as $key => $service)
            <div class="pg-tabs__panel" role="tabpanel" id="anim-panel-{{ $key }}" aria-labelledby="anim-tab-{{ $key }}" tabindex="0"
                @if (! $loop->first) hidden @endif>
                <x-dynamic-component :component="'site.anim.'.$key" :service="$service" :heading-level="3" />
            </div>
        @endforeach
    </div>
</x-site.section>
