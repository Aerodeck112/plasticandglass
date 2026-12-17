<x-filament-panels::page>
    @include('filament.crm.partials.styles')
    <style>
        .crm-cal-bar { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; }
        .crm-btn { border: 1px solid var(--gray-300); background: #fff; border-radius: .5rem; padding: .35rem .7rem; font-size: .8125rem; font-weight: 600; cursor: pointer; color: inherit; }
        .dark .crm-btn { background: rgba(255,255,255,.05); border-color: rgba(255,255,255,.15); }
        .crm-btn.is-active { background: var(--primary-600); border-color: var(--primary-600); color: #fff; }
        .crm-cal { width: 100%; border-collapse: collapse; table-layout: fixed; background: #fff; border: 1px solid var(--gray-200); }
        .dark .crm-cal { background: rgba(255,255,255,.03); border-color: rgba(255,255,255,.1); }
        .crm-cal th { font-size: .75rem; padding: .4rem .25rem; border: 1px solid var(--gray-200); text-align: center; background: var(--gray-50); }
        .crm-cal td { border: 1px solid var(--gray-200); vertical-align: top; padding: 2px; height: 3rem; }
        .dark .crm-cal th, .dark .crm-cal td { border-color: rgba(255,255,255,.1); }
        .dark .crm-cal th { background: rgba(255,255,255,.05); }
        .crm-cal td.is-hour { width: 3.25rem; font-size: .6875rem; color: var(--gray-500); text-align: right; padding: .2rem .35rem; background: var(--gray-50); }
        .dark .crm-cal td.is-hour { background: rgba(255,255,255,.05); }
        .crm-cal td.is-slot { cursor: pointer; }
        .crm-cal td.is-slot:hover { background: var(--primary-50); }
        .dark .crm-cal td.is-slot:hover { background: rgba(255,255,255,.06); }
        .crm-cal td.is-month { height: 6.5rem; }
        .crm-cal td.is-out { background: var(--gray-50); color: var(--gray-400); }
        .dark .crm-cal td.is-out { background: rgba(0,0,0,.2); }
        .crm-cal .is-today { box-shadow: inset 0 0 0 2px var(--primary-500); }
        .crm-daynum { font-size: .75rem; font-weight: 700; background: none; border: 0; cursor: pointer; color: inherit; padding: .1rem .25rem; }
        .crm-event { display: block; width: 100%; text-align: left; border: 0; border-left: 4px solid var(--gray-400); border-radius: .25rem; padding: .15rem .3rem; margin-bottom: 2px; font-size: .6875rem; line-height: 1.25; background: var(--gray-100); color: inherit; cursor: pointer; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
        .dark .crm-event { background: rgba(255,255,255,.08); }
        .crm-event.is-cancelled { text-decoration: line-through; opacity: .55; }
        .crm-legend { display: inline-flex; align-items: center; gap: .3rem; font-size: .75rem; }
        .crm-legend i { width: .7rem; height: .7rem; border-radius: 2px; display: inline-block; }
    </style>

    <div class="crm-cal-bar">
        <div class="crm-row">
            <button type="button" class="crm-btn" wire:click="shift(-1)" aria-label="Înapoi">‹</button>
            <button type="button" class="crm-btn" wire:click="goToday">Azi</button>
            <button type="button" class="crm-btn" wire:click="shift(1)" aria-label="Înainte">›</button>
            <strong>{{ $this->heading() }}</strong>
        </div>
        <div class="crm-row">
            @foreach (\App\Filament\Pages\Crm\AppointmentCalendar::MODES as $key => $label)
                <button type="button" wire:click="setMode('{{ $key }}')" @class(['crm-btn', 'is-active' => $this->mode === $key])>{{ $label }}</button>
            @endforeach
            <label class="crm-muted" for="crm-cal-color">Culori după</label>
            <select id="crm-cal-color" class="crm-select" wire:model.live="colorBy">
                @foreach (\App\Filament\Pages\Crm\AppointmentCalendar::COLOR_BY as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if ($legend !== [])
        <div class="crm-row">
            @foreach ($legend as $label => $color)
                <span class="crm-legend"><i style="background: {{ $color }};"></i>{{ $label }}</span>
            @endforeach
        </div>
    @endif

    <div class="crm-scroll">
        @if ($this->mode === 'month')
            <table class="crm-cal" style="min-width: 640px;">
                <thead>
                    <tr>
                        @foreach (array_slice($days, 0, 7) as $day)
                            <th>{{ ucfirst($day->locale('ro')->isoFormat('ddd')) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_chunk($days, 7) as $week)
                        <tr>
                            @foreach ($week as $day)
                                @php $key = $day->toDateString(); @endphp
                                <td wire:key="m-{{ $key }}"
                                    @class(['is-month', 'is-slot' => $canCreate, 'is-out' => $day->month !== $currentMonth, 'is-today' => $key === $today])
                                    @if ($canCreate) wire:click="openCreate('{{ $key }} 09:00')" @endif>
                                    <button type="button" class="crm-daynum" wire:click.stop="showDay('{{ $key }}')" title="Deschide ziua">{{ $day->day }}</button>
                                    @foreach (($byDay[$key] ?? collect())->take(4) as $event)
                                        <button type="button" wire:click.stop="openEdit({{ $event->id }})" wire:key="e-{{ $event->id }}"
                                                @class(['crm-event', 'is-cancelled' => in_array($event->status?->value, ['cancelled', 'no_show'], true)])
                                                style="border-left-color: {{ $this->colorFor($event) }};"
                                                title="{{ $event->starts_at->format('H:i') }} {{ $event->title }} – {{ $event->status?->label() }}">
                                            {{ $event->all_day ? '' : $event->starts_at->format('H:i') }} {{ $event->title }}
                                        </button>
                                    @endforeach
                                    @if (($byDay[$key] ?? collect())->count() > 4)
                                        <button type="button" class="crm-daynum crm-link" wire:click.stop="showDay('{{ $key }}')">+{{ $byDay[$key]->count() - 4 }} altele</button>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <table class="crm-cal" style="min-width: {{ count($days) > 1 ? '760px' : '320px' }};">
                <thead>
                    <tr>
                        <th style="width:3.25rem;"></th>
                        @foreach ($days as $day)
                            <th @class(['is-today' => $day->toDateString() === $today])>
                                <button type="button" class="crm-daynum" wire:click="showDay('{{ $day->toDateString() }}')">
                                    {{ ucfirst($day->locale('ro')->isoFormat('ddd D.MM')) }}
                                </button>
                            </th>
                        @endforeach
                    </tr>
                    <tr>
                        <td class="is-hour">toată ziua / alte ore</td>
                        @foreach ($days as $day)
                            @php
                                $key = $day->toDateString();
                                $outside = ($byDay[$key] ?? collect())->filter(fn ($e) => $e->all_day || $e->starts_at->hour < $hours[0] || $e->starts_at->hour > end($hours));
                            @endphp
                            <td wire:key="a-{{ $key }}">
                                @foreach ($outside as $event)
                                    <button type="button" wire:click.stop="openEdit({{ $event->id }})" wire:key="e-{{ $event->id }}"
                                            @class(['crm-event', 'is-cancelled' => in_array($event->status?->value, ['cancelled', 'no_show'], true)])
                                            style="border-left-color: {{ $this->colorFor($event) }};">
                                        {{ $event->all_day ? '' : $event->starts_at->format('H:i') }} {{ $event->title }}
                                    </button>
                                @endforeach
                            </td>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($hours as $hour)
                        <tr>
                            <td class="is-hour">{{ sprintf('%02d:00', $hour) }}</td>
                            @foreach ($days as $day)
                                @php
                                    $key = $day->toDateString();
                                    $events = ($byDay[$key] ?? collect())->filter(fn ($e) => ! $e->all_day && $e->starts_at->hour === $hour);
                                @endphp
                                <td wire:key="s-{{ $key }}-{{ $hour }}" @class(['is-slot' => $canCreate])
                                    @if ($canCreate) wire:click="openCreate('{{ $key }} {{ sprintf('%02d:00', $hour) }}')" @endif>
                                    @foreach ($events as $event)
                                        <button type="button" wire:click.stop="openEdit({{ $event->id }})" wire:key="e-{{ $event->id }}"
                                                @class(['crm-event', 'is-cancelled' => in_array($event->status?->value, ['cancelled', 'no_show'], true)])
                                                style="border-left-color: {{ $this->colorFor($event) }};"
                                                title="{{ $event->title }} – {{ $event->status?->label() }}{{ $event->customer ? ' – '.$event->customer->display_name : '' }}">
                                            {{ $event->starts_at->format('H:i') }}{{ $event->ends_at ? '–'.$event->ends_at->format('H:i') : '' }}
                                            {{ $event->title }}{{ $event->vehicle ? ' · '.$event->vehicle->plate : '' }}
                                        </button>
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <p class="crm-muted">
        @if ($canCreate)
            Clic pe un interval liber pentru o programare nouă; clic pe o programare pentru a o modifica.
        @else
            Clic pe o programare pentru detalii.
        @endif
    </p>
</x-filament-panels::page>
