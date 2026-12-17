@php
    $num = fn ($value): string => number_format((float) $value, 0, ',', '.');
    $money = fn ($value): string => number_format((float) $value, 4, ',', '.').' '.$currency;
@endphp

<x-filament-panels::page>
    <div class="pg-ai-admin">
        <div class="pg-ai-admin__row">
            @foreach ([7, 30, 90] as $option)
                <x-filament::button
                    size="sm"
                    :color="$days === $option ? 'primary' : 'gray'"
                    wire:click="setDays({{ $option }})"
                >
                    Ultimele {{ $option }} zile
                </x-filament::button>
            @endforeach
            @unless ($enabled)
                <x-filament::badge color="gray">AI dezactivat din setări</x-filament::badge>
            @endunless
        </div>

        <div class="pg-ai-admin__stats">
            <div class="pg-ai-admin__stat"><span>Apeluri</span><strong>{{ $num($totals['calls']) }}</strong></div>
            <div class="pg-ai-admin__stat"><span>Tokeni intrare</span><strong>{{ $num($totals['tokens_in']) }}</strong></div>
            <div class="pg-ai-admin__stat"><span>Tokeni ieșire</span><strong>{{ $num($totals['tokens_out']) }}</strong></div>
            <div class="pg-ai-admin__stat"><span>Cost estimat</span><strong>{{ $money($totals['cost']) }}</strong></div>
            <div class="pg-ai-admin__stat"><span>Erori</span><strong>{{ $num($totals['errors']) }}</strong></div>
            <div class="pg-ai-admin__stat"><span>Blocate de limite</span><strong>{{ $num($totals['blocked']) }}</strong></div>
        </div>

        <x-filament::section>
            <x-slot name="heading">Limite (bugete)</x-slot>
            <x-slot name="description">Când o limită este atinsă, apelurile AI sunt refuzate până la resetare (zilnic la miezul nopții, lunar la început de lună).</x-slot>

            @foreach ($budgets as $group)
                <h4 style="margin: .5rem 0; font-weight: 600;">{{ $group['title'] }}</h4>
                <div class="pg-ai-admin__budgets">
                    @foreach ($group['rows'] as $row)
                        @php
                            $isCost = str_ends_with($row['key'], '_cost');
                            $percent = $row['limit'] === null ? null : ($row['limit'] > 0 ? min(100, round(100 * $row['used'] / $row['limit'])) : 100);
                            $state = $percent === null ? '' : ($percent >= 100 ? 'pg-ai-admin__bar--over' : ($percent >= 80 ? 'pg-ai-admin__bar--warn' : ''));
                        @endphp
                        <div class="pg-ai-admin__budget">
                            <span>{{ __('ai.budget.'.$row['key']) }}</span>
                            <strong>{{ $isCost ? $money($row['used']) : $num($row['used']) }}</strong>
                            @if ($row['limit'] === null)
                                <span class="pg-ai-admin__muted">fără limită</span>
                            @else
                                <div class="pg-ai-admin__bar {{ $state }}" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-label="{{ __('ai.budget.'.$row['key']) }}">
                                    <span style="width: {{ $percent }}%"></span>
                                </div>
                                <span class="pg-ai-admin__muted">{{ $percent }}% din {{ $isCost ? $money($row['limit']) : $num($row['limit']) }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach

            @if ($userBudget !== [])
                <p class="pg-ai-admin__muted" style="margin-top: 1rem;">
                    Limită per utilizator admin:
                    @foreach ($userBudget as $key => $limit)
                        {{ __('ai.budget.'.$key) }}: {{ str_ends_with($key, '_cost') ? $money($limit) : $num($limit) }}@if (! $loop->last); @endif
                    @endforeach
                </p>
            @endif
        </x-filament::section>

        @foreach (['Pe funcții' => $byFeature, 'Pe utilizatori' => $byUser, 'Pe zile' => $byDay] as $heading => $rows)
            <x-filament::section>
                <x-slot name="heading">{{ $heading }}</x-slot>

                @if ($rows->isEmpty())
                    <p class="pg-ai-admin__empty">Nu există apeluri AI în perioada selectată.</p>
                @else
                    @php($maxCost = max(0.0001, (float) $rows->max('cost')))
                    <table class="pg-ai-admin__table">
                        <thead>
                            <tr>
                                <th scope="col">{{ $heading === 'Pe zile' ? 'Zi' : ($heading === 'Pe funcții' ? 'Funcție' : 'Utilizator') }}</th>
                                <th scope="col" class="pg-ai-admin__num">Apeluri</th>
                                <th scope="col" class="pg-ai-admin__num">Tokeni intrare</th>
                                <th scope="col" class="pg-ai-admin__num">Tokeni ieșire</th>
                                <th scope="col" class="pg-ai-admin__num">Cost estimat</th>
                                <th scope="col" aria-hidden="true"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <th scope="row" style="text-transform: none; font-size: .875rem; color: inherit; letter-spacing: 0;">{{ $row['label'] }}</th>
                                    <td class="pg-ai-admin__num">{{ $num($row['calls']) }}</td>
                                    <td class="pg-ai-admin__num">{{ $num($row['tokens_in']) }}</td>
                                    <td class="pg-ai-admin__num">{{ $num($row['tokens_out']) }}</td>
                                    <td class="pg-ai-admin__num">{{ $money($row['cost']) }}</td>
                                    <td aria-hidden="true"><div class="pg-ai-admin__bar"><span style="width: {{ round(100 * $row['cost'] / $maxCost) }}%"></span></div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-filament::section>
        @endforeach
    </div>

    @include('filament.ai.partials.styles')
</x-filament-panels::page>
