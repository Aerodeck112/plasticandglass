<x-filament-panels::page>
    <div class="pg-ai-admin">
        @unless ($available)
            <x-filament::section>
                <p class="pg-ai-admin__muted">
                    Asistentul AI nu este configurat sau este dezactivat. Acțiunile rapide funcționează în continuare:
                    datele sunt calculate direct de sistem, fără AI.
                </p>
            </x-filament::section>
        @endunless

        @if ($quickActions !== [])
            <x-filament::section>
                <x-slot name="heading">Acțiuni rapide</x-slot>
                <x-slot name="description">Cifrele sunt calculate de sistem din datele la care aveți acces; AI-ul doar le comentează.</x-slot>

                <div class="pg-ai-admin__row">
                    @foreach ($quickActions as $name => $label)
                        <x-filament::button color="gray" size="sm" wire:click="quick('{{ $name }}')" wire:loading.attr="disabled">
                            {{ $label }}
                        </x-filament::button>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        <x-filament::section>
            <x-slot name="heading">Conversație</x-slot>
            <x-slot name="description">
                Răspunsurile sunt ciorne care trebuie verificate. Asistentul nu poate trimite e-mailuri, publica sau modifica date:
                orice propunere devine ciornă doar după ce apăsați „Creează draft”.
            </x-slot>

            @if ($messages->isEmpty())
                <p class="pg-ai-admin__empty">
                    Exemple: „Rezumă solicitarea PG-L-…”, „Scrie un răspuns pentru solicitarea PG-L-…”, „Propune o ofertă pentru PG-L-…”,
                    „Analizează prospectul …”, „Propune un articol de blog despre …”.
                </p>
            @else
                <ol class="pg-ai-admin__log" aria-live="polite">
                    @foreach ($messages as $message)
                        @php($isUser = $message->role === \App\Enums\AiMessageRole::User)
                        <li class="pg-ai-admin__msg pg-ai-admin__msg--{{ $isUser ? 'user' : 'assistant' }}" wire:key="msg-{{ $message->getKey() }}">
                            <div class="pg-ai-admin__head">
                                <strong>{{ $isUser ? __('ai.roles.you') : 'Asistent' }}</strong>
                                <span>{{ $message->created_at?->timezone('Europe/Bucharest')->format('d.m.Y H:i') }}</span>
                                @if (! $isUser && ($message->meta['mode'] ?? null) === 'computed')
                                    <x-filament::badge color="gray">Calculat de sistem, fără AI</x-filament::badge>
                                @elseif (! $isUser && ($message->meta['mode'] ?? null) === 'ai')
                                    <x-filament::badge color="info">Ciornă AI</x-filament::badge>
                                @endif
                            </div>
                            <div class="pg-ai-admin__text">{{ $message->content }}</div>

                            @foreach ((array) ($message->meta['proposals'] ?? []) as $proposal)
                                <div class="pg-ai-admin__proposal" wire:key="proposal-{{ $proposal['id'] }}">
                                    <strong>{{ $proposal['label'] ?? 'Propunere' }}</strong>
                                    <pre>{{ $proposal['preview'] ?? '' }}</pre>
                                    <div class="pg-ai-admin__row">
                                        @if (($proposal['status'] ?? 'pending') === 'pending')
                                            <x-filament::button size="sm" wire:click="confirmProposal('{{ $proposal['id'] }}')" wire:loading.attr="disabled">
                                                Creează draft
                                            </x-filament::button>
                                            <x-filament::button size="sm" color="gray" wire:click="dismissProposal('{{ $proposal['id'] }}')" wire:loading.attr="disabled">
                                                Renunță
                                            </x-filament::button>
                                        @elseif ($proposal['status'] === 'confirmed')
                                            <x-filament::badge color="success">Ciornă creată</x-filament::badge>
                                            @if ($url = $linkFor($proposal))
                                                <x-filament::link :href="$url">Deschide ciorna</x-filament::link>
                                            @endif
                                        @else
                                            <x-filament::badge color="gray">Propunere respinsă</x-filament::badge>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </li>
                    @endforeach
                </ol>
            @endif

            <form wire:submit="send" class="pg-ai-admin__composer" style="margin-top: 1rem;">
                <label for="pg-ai-prompt" class="pg-ai-admin__muted">Mesajul dvs.</label>
                <textarea
                    id="pg-ai-prompt"
                    class="pg-ai-admin__textarea"
                    wire:model="prompt"
                    maxlength="4000"
                    @disabled(! $available)
                    placeholder="{{ $available ? 'Scrieți întrebarea…' : 'Chatul necesită AI configurat. Folosiți acțiunile rapide.' }}"
                ></textarea>
                @error('prompt')
                    <p class="pg-ai-admin__note" role="alert">{{ $message }}</p>
                @enderror
                <div class="pg-ai-admin__row">
                    <x-filament::button type="submit" :disabled="! $available" wire:loading.attr="disabled" wire:target="send">
                        Trimite
                    </x-filament::button>
                    <x-filament::button type="button" color="gray" wire:click="newConversation">Conversație nouă</x-filament::button>
                    <span class="pg-ai-admin__muted" wire:loading wire:target="send, quick, confirmProposal">Se lucrează…</span>
                </div>
            </form>
        </x-filament::section>
    </div>

    @include('filament.ai.partials.styles')
</x-filament-panels::page>
