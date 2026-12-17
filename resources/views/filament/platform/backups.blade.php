<x-filament-panels::page>
    @php
        $backups = $this->getBackups();
        $running = $this->hasRunning();
        $canCreate = static::can('backups.create');
        $cell = 'padding:.5rem .6rem;vertical-align:top;';
        $head = 'text-align:left;border-bottom:1px solid rgba(127,127,127,.3);font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;opacity:.75;';
        $row = 'border-bottom:1px solid rgba(127,127,127,.15);';
        $size = function (int $bytes): string {
            if ($bytes >= 1073741824) { return number_format($bytes / 1073741824, 2, ',', '.').' GB'; }
            if ($bytes >= 1048576) { return number_format($bytes / 1048576, 1, ',', '.').' MB'; }
            return number_format(max(0, $bytes) / 1024, 0, ',', '.').' KB';
        };
        $phases = ['init' => 'pregătire', 'database' => 'export bază de date', 'scan' => 'inventar fișiere', 'archive' => 'arhivare fișiere', 'finalize' => 'finalizare și verificare', 'upload' => 'trimitere la destinația externă'];
    @endphp

    @if ($running && $canCreate)
        <div wire:poll.3s="tick"></div>
    @endif

    @unless ($this->encryptionEnabled())
        <x-filament::section>
            <div role="alert" style="display:flex;gap:.75rem;align-items:flex-start;color:#b45309;">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" style="width:1.5rem;height:1.5rem;flex:none;" />
                <p style="font-weight:600;">{{ __('platform.backup.unencrypted_warning') }}</p>
            </div>
        </x-filament::section>
    @endunless

    @unless ($this->remoteConfigured())
        <x-filament::section>
            <p style="font-size:.9rem;">Nu este configurată o destinație externă: copiile se păstrează doar pe acest server. Descărcați periodic o copie sau configurați mai jos FTP/FTPS ori o stocare compatibilă S3.</p>
        </x-filament::section>
    @endunless

    <x-filament::section>
        <x-slot name="heading">Copii de siguranță</x-slot>
        <x-slot name="description">Ultimele 100. Copiile vechi sunt șterse automat conform regulilor de retenție.</x-slot>

        @if ($backups->isEmpty())
            <p>Nu există încă nicio copie de siguranță. Folosiți butonul „Creează backup acum”.</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                    <thead>
                        <tr style="{{ $head }}">
                            <th style="{{ $cell }}">Creat la</th>
                            <th style="{{ $cell }}">Fișier</th>
                            <th style="{{ $cell }}">Conținut</th>
                            <th style="{{ $cell }}">Declanșare</th>
                            <th style="{{ $cell }}text-align:right;">Mărime</th>
                            <th style="{{ $cell }}">Stare</th>
                            <th style="{{ $cell }}">Acțiuni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($backups as $backup)
                            @php $progress = $this->progressOf($backup); @endphp
                            <tr style="{{ $row }}" wire:key="backup-{{ $backup->id }}">
                                <td style="{{ $cell }}white-space:nowrap;">{{ $backup->created_at?->timezone('Europe/Bucharest')->format('d.m.Y H:i') }}</td>
                                <td style="{{ $cell }}word-break:break-all;">
                                    {{ $backup->filename }}
                                    <div style="font-size:.75rem;opacity:.7;">
                                        {{ $backup->is_encrypted ? 'criptat' : 'necriptat' }}
                                        @if ($backup->verified_at) · verificat {{ $backup->verified_at->timezone('Europe/Bucharest')->format('d.m.Y H:i') }} @endif
                                        @if ($backup->restored_at) · restaurat {{ $backup->restored_at->timezone('Europe/Bucharest')->format('d.m.Y H:i') }} @endif
                                        @if ($backup->creator) · {{ $backup->creator->name }} @endif
                                    </div>
                                    @if ($backup->status === \App\Enums\BackupStatus::Failed && $backup->error)
                                        <div style="font-size:.75rem;color:#b91c1c;">{{ \Illuminate\Support\Str::limit($backup->error, 300) }}</div>
                                    @endif
                                </td>
                                <td style="{{ $cell }}">{{ $backup->type->getLabel() }}</td>
                                <td style="{{ $cell }}">{{ $backup->trigger->getLabel() }}</td>
                                <td style="{{ $cell }}text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;">{{ $backup->size > 0 ? $size((int) $backup->size) : '—' }}</td>
                                <td style="{{ $cell }}">
                                    <x-filament::badge :color="$backup->status->getColor()">{{ $backup->status->getLabel() }}</x-filament::badge>
                                    @if ($progress)
                                        <div style="margin-top:.35rem;font-size:.75rem;">{{ $progress['percent'] }}% – {{ $phases[$progress['phase']] ?? $progress['phase'] }}</div>
                                        <div role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress['percent'] }}" style="height:.35rem;background:rgba(127,127,127,.2);border-radius:2px;overflow:hidden;">
                                            <span style="display:block;height:100%;width:{{ $progress['percent'] }}%;background:#2563eb;"></span>
                                        </div>
                                    @endif
                                </td>
                                <td style="{{ $cell }}">
                                    @if ($backup->status === \App\Enums\BackupStatus::Completed)
                                        <div style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;">
                                            @if ($canCreate)
                                                <x-filament::link :href="route('platform.backups.download', ['backup' => $backup->id])" icon="heroicon-o-arrow-down-tray">Descarcă</x-filament::link>
                                            @endif
                                            {{ ($this->verifyAction)(['backup' => $backup->id]) }}
                                            {{ ($this->restoreAction)(['backup' => $backup->id]) }}
                                            {{ ($this->deleteAction)(['backup' => $backup->id]) }}
                                        </div>
                                    @elseif ($backup->status !== \App\Enums\BackupStatus::Running)
                                        {{ ($this->deleteAction)(['backup' => $backup->id]) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    @if ($this->lastVerification)
        <x-filament::section>
            <x-slot name="heading">Rezultatul verificării: {{ $this->lastVerification['filename'] }}</x-slot>
            @if ($this->lastVerification['ok'])
                <p>Arhiva este integră: sumă de control corectă, {{ $this->lastVerification['files'] }} fișiere și {{ $this->lastVerification['tables'] }} tabele corespund manifestului.</p>
            @else
                <ul style="list-style:disc;padding-left:1.25rem;color:#b91c1c;">
                    @foreach ($this->lastVerification['errors'] as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    @endif

    @if ($this->lastRestore)
        <x-filament::section>
            <x-slot name="heading">{{ $this->lastRestore['ok'] ? 'Restaurare încheiată' : 'Restaurare eșuată' }}: {{ $this->lastRestore['filename'] }}</x-slot>
            <ol style="list-style:decimal;padding-left:1.25rem;">
                @foreach ($this->lastRestore['steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
            @if ($this->lastRestore['checks'])
                <p style="margin-top:.5rem;font-weight:600;">Verificări după restaurare</p>
                <ul style="list-style:disc;padding-left:1.25rem;">
                    @foreach ($this->lastRestore['checks'] as $check)
                        <li>{{ $check }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($this->lastRestore['safety_backup'])
                <p style="margin-top:.5rem;">Starea dinaintea restaurării a fost păstrată în: <strong>{{ $this->lastRestore['safety_backup'] }}</strong></p>
            @endif
        </x-filament::section>
    @endif

    <form wire:submit="save" style="display:grid;gap:1rem;">
        {{ $this->form }}

        @if (static::can('settings.manage'))
            <div style="display:flex;gap:.75rem;flex-wrap:wrap;">
                <x-filament::button type="submit">Salvează setările</x-filament::button>
                <x-filament::button type="button" color="gray" wire:click="testDestination" wire:loading.attr="disabled" wire:target="testDestination">Testează conexiunea la destinația externă</x-filament::button>
            </div>
        @endif
    </form>
</x-filament-panels::page>
