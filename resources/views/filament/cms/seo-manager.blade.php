@php
    use App\Filament\Pages\Cms\SeoManager;

    $rows = $this->getRows();
    $cell = 'padding:0.625rem 0.75rem;vertical-align:top;border-top:1px solid rgba(128,128,128,.2);';
    $head = 'padding:0.625rem 0.75rem;text-align:left;font-weight:600;font-size:0.75rem;text-transform:uppercase;letter-spacing:.03em;opacity:.7;';
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;gap:1rem;align-items:end;">
            <label style="display:grid;gap:0.25rem;font-size:0.875rem;">
                <span>Tip de conținut</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="type">
                        <option value="all">Toate</option>
                        @foreach (SeoManager::TYPES as $key => $definition)
                            <option value="{{ $key }}">{{ $definition[0] }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>

            <label style="display:grid;gap:0.25rem;font-size:0.875rem;flex:1;min-width:14rem;">
                <span>Caută</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Titlu sau descriere…" />
                </x-filament::input.wrapper>
            </label>

            <label style="display:flex;gap:0.5rem;align-items:center;font-size:0.875rem;padding-bottom:0.5rem;">
                <x-filament::input.checkbox wire:model.live="onlyIssues" />
                <span>Doar înregistrările cu avertismente</span>
            </label>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Înregistrări: {{ $rows->count() }}</x-slot>
        <x-slot name="description">
            Lungimi recomandate: titlu {{ SeoManager::TITLE_MIN }}–{{ SeoManager::TITLE_MAX }} caractere,
            descriere {{ SeoManager::DESCRIPTION_MIN }}–{{ SeoManager::DESCRIPTION_MAX }} caractere.
            Valorile afișate cursiv sunt cele folosite implicit (titlul / rezumatul), când câmpul SEO este gol.
        </x-slot>

        @if ($rows->isEmpty())
            <p style="font-size:0.875rem;opacity:.7;">Nicio înregistrare pentru filtrele alese.</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:0.875rem;">
                    <thead>
                        <tr>
                            <th style="{{ $head }}">Înregistrare</th>
                            <th style="{{ $head }}">Titlu SEO</th>
                            <th style="{{ $head }}">Descriere SEO</th>
                            <th style="{{ $head }}">Avertismente</th>
                            <th style="{{ $head }}"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="seo-{{ $row['key'] }}">
                                <td style="{{ $cell }}min-width:12rem;">
                                    <div style="font-weight:600;">{{ $row['name'] }}</div>
                                    <div style="display:flex;gap:0.375rem;margin-top:0.25rem;flex-wrap:wrap;">
                                        <x-filament::badge color="gray">{{ $row['type_label'] }}</x-filament::badge>
                                        <x-filament::badge :color="$row['published'] ? 'success' : 'gray'">
                                            {{ $row['published'] ? 'Publicat' : 'Nepublicat' }}
                                        </x-filament::badge>
                                    </div>
                                </td>
                                <td style="{{ $cell }}min-width:14rem;">
                                    <div @if ($row['meta_title'] === '') style="font-style:italic;opacity:.75;" @endif>{{ $row['effective_title'] ?: '—' }}</div>
                                    <div style="margin-top:0.25rem;">
                                        <x-filament::badge :color="SeoManager::lengthColor($row['title_length'], SeoManager::TITLE_MIN, SeoManager::TITLE_MAX)">
                                            {{ $row['title_length'] }} caractere
                                        </x-filament::badge>
                                    </div>
                                </td>
                                <td style="{{ $cell }}min-width:18rem;">
                                    <div @if ($row['meta_description'] === '') style="font-style:italic;opacity:.75;" @endif>{{ $row['effective_description'] ?: '—' }}</div>
                                    <div style="margin-top:0.25rem;">
                                        <x-filament::badge :color="SeoManager::lengthColor($row['description_length'], SeoManager::DESCRIPTION_MIN, SeoManager::DESCRIPTION_MAX)">
                                            {{ $row['description_length'] }} caractere
                                        </x-filament::badge>
                                    </div>
                                </td>
                                <td style="{{ $cell }}">
                                    <div style="display:flex;gap:0.375rem;flex-wrap:wrap;">
                                        @forelse ($row['warnings'] as $warning)
                                            <x-filament::badge :color="str_contains($warning, 'duplicat') || str_contains($warning, 'Descriere lipsă') ? 'danger' : 'warning'">{{ $warning }}</x-filament::badge>
                                        @empty
                                            <x-filament::badge color="success">În regulă</x-filament::badge>
                                        @endforelse
                                    </div>
                                </td>
                                <td style="{{ $cell }}white-space:nowrap;text-align:right;">
                                    {{ ($this->editSeoAction)(['type' => $row['type'], 'id' => $row['id']]) }}
                                    @if ($row['edit_url'])
                                        <div style="margin-top:0.25rem;">
                                            <x-filament::link :href="$row['edit_url']" size="sm" color="gray">Deschide</x-filament::link>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
