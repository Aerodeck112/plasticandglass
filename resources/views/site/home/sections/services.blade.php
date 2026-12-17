<x-site.section id="servicii" :title="$title" :subtitle="$subtitle">
    <x-slot:aside>
        <x-site.cta :label="$content['cta_label'] ?? __('site.cta.all_services')" :url="$content['cta_url'] ?? route('site.services.index')" variant="quiet" location="home_services" />
    </x-slot:aside>
    <x-site.service-catalog :services="$data['services']" />
</x-site.section>
