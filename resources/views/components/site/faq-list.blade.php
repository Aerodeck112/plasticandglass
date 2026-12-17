@props(['faqs' => [], 'name' => null])
{{-- Accessible accordion: native <details>/<summary> (keyboard + screen-reader support built in, works without JS). --}}
<div {{ $attributes->class('pg-faq') }}>
    @foreach ($faqs as $faq)
        @php
            $question = is_array($faq) ? ($faq['question'] ?? '') : $faq->question;
            $answer = is_array($faq) ? ($faq['answer'] ?? '') : $faq->answer;
        @endphp
        @continue(blank($question) || blank($answer))
        <details class="pg-faq__item" @if ($name) name="{{ $name }}" @endif data-faq-item>
            <summary class="pg-faq__q">
                <span>{{ $question }}</span>
                <x-site.icon name="plus" class="pg-faq__mark" />
            </summary>
            <div class="pg-faq__a pg-prose">{{ \App\View\Site\Html::clean($answer) }}</div>
        </details>
    @endforeach
</div>
