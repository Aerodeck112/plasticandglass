{{-- Shared body of CMS pages: rich text + structured blocks. --}}
@if (filled($page->body))
    <div class="pg-prose">{{ \App\View\Site\Html::clean($page->body) }}</div>
@endif
@if ($page->blocks)
    <div class="pg-blocks">
        <x-site.blocks :blocks="$page->blocks" />
    </div>
@endif
