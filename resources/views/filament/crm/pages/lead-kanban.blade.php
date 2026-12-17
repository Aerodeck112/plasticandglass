<x-filament-panels::page>
    @include('filament.crm.partials.styles')
    <style>
        .crm-board { display: flex; gap: .75rem; overflow-x: auto; padding-bottom: 1rem; align-items: flex-start; -webkit-overflow-scrolling: touch; }
        .crm-col { flex: 0 0 280px; width: 280px; border-radius: .75rem; background: var(--gray-100); display: flex; flex-direction: column; max-height: 75vh; border-top: 4px solid var(--gray-400); }
        .dark .crm-col { background: rgba(255,255,255,.04); }
        .crm-col.is-target { outline: 2px dashed var(--primary-500); outline-offset: 2px; }
        .crm-col-head { padding: .625rem .75rem .375rem; }
        .crm-col-title { font-weight: 700; font-size: .875rem; display: flex; justify-content: space-between; gap: .5rem; }
        .crm-col-body { padding: .375rem .5rem .625rem; overflow-y: auto; display: grid; gap: .5rem; min-height: 4rem; }
        .crm-kcard { position: relative; border: 1px solid var(--gray-200); border-radius: .625rem; background: #fff; padding: .5rem .625rem .5rem 1.9rem; font-size: .8125rem; line-height: 1.35; }
        .dark .crm-kcard { background: var(--gray-900); border-color: rgba(255,255,255,.1); }
        .crm-kcard.is-dragging { opacity: .35; }
        .crm-handle { position: absolute; left: 0; top: 0; bottom: 0; width: 1.6rem; display: flex; align-items: center; justify-content: center; cursor: grab; touch-action: none; color: var(--gray-400); user-select: none; border-right: 1px dashed var(--gray-200); font-size: 1rem; }
        .crm-ghost { position: fixed; z-index: 60; pointer-events: none; width: 264px; opacity: .92; box-shadow: 0 10px 25px rgba(0,0,0,.25); transform: rotate(2deg); }
        .crm-badge { display: inline-block; border-radius: 999px; padding: 0 .45rem; font-size: .6875rem; font-weight: 700; background: var(--gray-200); color: var(--gray-700); }
        .crm-badge.is-danger { background: var(--danger-100); color: var(--danger-700); }
        .crm-badge.is-warning { background: var(--warning-100); color: var(--warning-700); }
        .crm-kcard select { margin-top: .375rem; width: 100%; font-size: .75rem; padding: .2rem .4rem; }
    </style>

    <div class="crm-row">
        <label class="crm-muted" for="crm-kanban-assignee">Responsabil</label>
        <select id="crm-kanban-assignee" class="crm-select" wire:model.live="assignee">
            @foreach ($this->assigneeOptions() as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
        <span class="crm-muted">
            @if ($canMove)
                Trageți cardul de mânerul din stânga (⋮⋮) în altă coloană – funcționează și pe telefon – sau folosiți „Mută în…”.
            @else
                Vizualizare – nu aveți dreptul de a muta solicitări.
            @endif
        </span>
    </div>

    <div
        class="crm-board"
        x-data="{
            drag: null,
            start(event, id, stage) {
                if (event.button !== undefined && event.button !== 0) return;
                const card = event.target.closest('[data-lead]');
                const rect = card.getBoundingClientRect();
                const ghost = card.cloneNode(true);
                ghost.classList.add('crm-ghost');
                ghost.querySelectorAll('select').forEach((el) => el.remove());
                document.body.appendChild(ghost);
                card.classList.add('is-dragging');
                this.drag = { id, stage, card, ghost, dx: event.clientX - rect.left, dy: event.clientY - rect.top, target: null };
                event.target.setPointerCapture?.(event.pointerId);
                this.move(event);
            },
            move(event) {
                if (! this.drag) return;
                event.preventDefault();
                this.drag.ghost.style.left = (event.clientX - this.drag.dx) + 'px';
                this.drag.ghost.style.top = (event.clientY - this.drag.dy) + 'px';
                const under = document.elementFromPoint(event.clientX, event.clientY);
                const column = under ? under.closest('[data-stage]') : null;
                this.$root.querySelectorAll('.is-target').forEach((el) => el.classList.remove('is-target'));
                this.drag.target = column ? Number(column.dataset.stage) : null;
                if (column && this.drag.target !== this.drag.stage) column.classList.add('is-target');
                const box = this.$root.getBoundingClientRect();
                if (event.clientX > box.right - 40) this.$root.scrollLeft += 18;
                if (event.clientX < box.left + 40) this.$root.scrollLeft -= 18;
            },
            end() {
                if (! this.drag) return;
                const { id, stage, card, ghost, target } = this.drag;
                ghost.remove();
                card.classList.remove('is-dragging');
                this.$root.querySelectorAll('.is-target').forEach((el) => el.classList.remove('is-target'));
                this.drag = null;
                if (target && target !== stage) this.$wire.moveLead(id, target);
            },
        }"
        x-on:pointermove.window="move($event)"
        x-on:pointerup.window="end()"
        x-on:pointercancel.window="end()"
    >
        @foreach ($columns as $column)
            @php
                $stage = $column['stage'];
                $color = in_array($stage->color, ['gray', 'info', 'primary', 'success', 'warning', 'danger'], true) ? $stage->color : 'gray';
            @endphp
            <section class="crm-col" data-stage="{{ $stage->id }}" style="border-top-color: var(--{{ $color }}-500);" wire:key="stage-{{ $stage->id }}">
                <header class="crm-col-head">
                    <div class="crm-col-title">
                        <span>{{ $stage->name }}</span>
                        <span class="crm-badge">{{ $column['total'] }}</span>
                    </div>
                    @if ($column['value'] > 0)
                        <div class="crm-muted">valoare estimată: {{ \App\Support\Money::format($column['value']) }}</div>
                    @endif
                </header>
                <div class="crm-col-body">
                    @forelse ($column['leads'] as $lead)
                        <article class="crm-kcard" data-lead="{{ $lead->id }}" wire:key="lead-{{ $lead->id }}">
                            @if ($canMove)
                                <span class="crm-handle" title="Trageți pentru a muta" aria-hidden="true"
                                      x-on:pointerdown.prevent="start($event, {{ $lead->id }}, {{ $stage->id }})">⋮⋮</span>
                            @endif
                            <div class="crm-between">
                                <a class="crm-link" href="{{ \App\Filament\Resources\Crm\Leads\LeadResource::getUrl('view', ['record' => $lead]) }}">{{ $lead->reference }}</a>
                                <span class="crm-muted">{{ $lead->created_at?->format('d.m') }}</span>
                            </div>
                            <div style="font-weight:600;">{{ $lead->contact_display_name ?: 'Fără nume' }}</div>
                            @if ($lead->title)
                                <div>{{ \Illuminate\Support\Str::limit($lead->title, 70) }}</div>
                            @endif
                            <div class="crm-muted">
                                {{ $lead->type?->label() }}@if ($lead->service) · {{ $lead->service->title }}@endif
                                @if ($lead->vehicle) · {{ $lead->vehicle->label }}@endif
                            </div>
                            @if ($lead->contact_phone || $lead->customer?->phone)
                                <div><a class="crm-link" href="tel:{{ $lead->contact_phone ?: $lead->customer?->phone }}">{{ $lead->contact_phone ?: $lead->customer?->phone }}</a></div>
                            @endif
                            <div class="crm-row" style="margin-top:.25rem;">
                                @if ($lead->estimated_value)
                                    <span class="crm-badge">{{ \App\Support\Money::format($lead->estimated_value) }}</span>
                                @endif
                                @if (in_array($lead->priority?->value, ['high', 'urgent'], true))
                                    <span class="crm-badge is-danger">{{ $lead->priority->label() }}</span>
                                @endif
                                @if (! $lead->contacted_at && ! $lead->closed_at)
                                    <span class="crm-badge is-warning">necontactat</span>
                                @endif
                                @if ($lead->via_insurance)
                                    <span class="crm-badge">asigurare</span>
                                @endif
                            </div>
                            <div class="crm-muted" style="margin-top:.25rem;">{{ $lead->assignee?->name ?? 'Nealocat' }}</div>
                            @if ($stage->is_lost && $lead->lost_reason)
                                <div class="crm-muted">Motiv: {{ \Illuminate\Support\Str::limit($lead->lost_reason, 80) }}</div>
                            @endif
                            @if ($canMove)
                                <select class="crm-select" aria-label="Mută {{ $lead->reference }} în altă etapă"
                                        x-on:change="if ($event.target.value) { $wire.moveLead({{ $lead->id }}, Number($event.target.value)); $event.target.value = ''; }">
                                    <option value="">Mută în…</option>
                                    @foreach ($stageOptions as $id => $name)
                                        @if ($id !== $stage->id)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            @endif
                        </article>
                    @empty
                        <p class="crm-muted" style="text-align:center;padding:.75rem 0;">Nicio solicitare</p>
                    @endforelse
                    @if ($column['total'] > $column['leads']->count())
                        <a class="crm-link" style="text-align:center;font-size:.8125rem;"
                           href="{{ \App\Filament\Resources\Crm\Leads\LeadResource::getUrl('index') }}">
                            + încă {{ $column['total'] - $column['leads']->count() }} în listă
                        </a>
                    @endif
                </div>
            </section>
        @endforeach
    </div>

</x-filament-panels::page>
