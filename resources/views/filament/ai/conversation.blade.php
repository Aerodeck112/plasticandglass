<x-filament-panels::page>
    <div wire:poll.15s class="pg-ai-admin">
        <x-filament::section>
            <x-slot name="heading">Detalii</x-slot>

            <dl class="pg-ai-admin__meta">
                <div>
                    <dt>Status</dt>
                    <dd><x-filament::badge :color="$conversation->status->getColor()">{{ $conversation->status->getLabel() }}</x-filament::badge></dd>
                </div>
                <div>
                    <dt>Începută</dt>
                    <dd>{{ $conversation->created_at?->timezone('Europe/Bucharest')->format('d.m.Y H:i') }}</dd>
                </div>
                <div>
                    <dt>Operator</dt>
                    <dd>{{ $conversation->assignee?->name ?? '—' }}</dd>
                </div>
                @if ($conversation->handoff_at)
                    <div>
                        <dt>Operator solicitat la</dt>
                        <dd>{{ $conversation->handoff_at->timezone('Europe/Bucharest')->format('d.m.Y H:i') }}</dd>
                    </div>
                @endif
                @if ($conversation->lead)
                    <div>
                        <dt>Solicitare CRM</dt>
                        <dd>
                            @if ($leadUrl)
                                <x-filament::link :href="$leadUrl">{{ $conversation->lead->reference }}</x-filament::link>
                            @else
                                {{ $conversation->lead->reference }}
                            @endif
                        </dd>
                    </div>
                @endif
                @if ($showContact && ($conversation->visitor_name || $conversation->visitor_phone || $conversation->visitor_email))
                    <div>
                        <dt>Vizitator</dt>
                        <dd>{{ collect([$conversation->visitor_name, $conversation->visitor_phone, $conversation->visitor_email])->filter()->implode(' · ') }}</dd>
                    </div>
                @endif
            </dl>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Transcriere</x-slot>

            @if ($messages->isEmpty())
                <p class="pg-ai-admin__empty">Nu există mesaje în această conversație.</p>
            @else
                <ol class="pg-ai-admin__log">
                    @foreach ($messages as $message)
                        <li class="pg-ai-admin__msg pg-ai-admin__msg--{{ $message['role'] }}">
                            <div class="pg-ai-admin__head">
                                <strong>{{ $message['who'] }}</strong>
                                <span>{{ $message['at'] }}</span>
                                @if ($message['flagged'])
                                    <x-filament::badge color="warning">Semnalat</x-filament::badge>
                                @endif
                            </div>
                            <div class="pg-ai-admin__text">{{ $message['text'] }}</div>
                            @if ($message['note'])
                                <p class="pg-ai-admin__note">{{ $message['note'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-filament::section>

        @if ($photos->isNotEmpty())
            <x-filament::section>
                <x-slot name="heading">Fotografii trimise de vizitator</x-slot>

                <ul class="pg-ai-admin__photos">
                    @foreach ($photos as $photo)
                        <li>
                            <x-filament::link :href="route('ai.attachments.show', ['attachment' => $photo->getKey()])" target="_blank">
                                {{ $photo->original_name }} ({{ number_format($photo->size / 1024, 0, ',', '.') }} KB)
                            </x-filament::link>
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif
    </div>

    @include('filament.ai.partials.styles')
</x-filament-panels::page>
