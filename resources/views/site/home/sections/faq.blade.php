<x-site.section id="intrebari" :title="$title" :subtitle="$subtitle" alt>
    <x-slot:aside>
        <x-site.cta :label="$content['cta_label'] ?? __('site.home.faq.cta')" :url="$content['cta_url'] ?? route('site.faq')" variant="quiet" location="home_faq" />
    </x-slot:aside>
    <x-site.faq-list :faqs="$data['faqs']" name="home-faq" class="pg-faq--wide" />
</x-site.section>
