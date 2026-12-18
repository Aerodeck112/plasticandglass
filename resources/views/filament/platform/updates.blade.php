<x-filament-panels::page>
    @php
        $current = $this->getCurrent();
        $candidate = $this->getRollbackCandidate();
        $history = $this->getHistory();
        $incoming = $this->getIncoming();
        $canInstall = static::can('updates.install');
        $cell = 'padding:.5rem .6rem;vertical-align:top;';
        $head = 'text-align:left;border-bottom:1px solid rgba(127,127,127,.3);font-size:.75rem;text-transform:uppercase;opacity:.75;';
        $row = 'border-bottom:1px solid rgba(127,127,127,.15);';
        $fmt = fn ($date) => $date?->timezone('Europe/Bucharest')->format('d.m.Y H:i') ?? '—';
    @endphp

    <x-filament::section>
        <x-slot name="heading">Versiune instalată: {{ config('platform.version') }}</x-slot>
        <p style="font-size:.9rem;">
            @if ($this->signatureRequired())
                Sunt acceptate doar pachete semnate digital de producător (Ed25519). Pachetele modificate sau nesemnate sunt respinse.
            @else
                <strong style="color:#b91c1c;">Atenție: pachetele nesemnate sunt permise (PLATFORM_ALLOW_UNSIGNED_UPDATES). Folosiți această setare doar în dezvoltare.</strong>
            @endif
        </p>
    </x-filament::section>

    @if ($this->emergencyToken)
        <x-filament::section>
            <x-slot name="heading">Cod de rollback de urgență (afișat o singură dată)</x-slot>
            <p style="font-family:monospace;font-size:1.05rem;word-break:break-all;user-select:all;">{{ $this->emergencyToken }}</p>
            <p style="font-size:.85rem;margin-top:.5rem;">Notați codul acum. Se folosește la adresa <strong>{{ url('/emergency-rollback.php') }}</strong> dacă panoul de administrare nu mai pornește după o actualizare. Este valabil o singură dată.</p>
        </x-filament::section>
    @endif

    @if ($current && $current['status'] === 'staged')
        <x-filament::section>
            <x-slot name="heading">Pachet verificat: {{ $current['from_version'] }} → {{ $current['to_version'] }}</x-slot>
            <ul style="list-style:disc;padding-left:1.25rem;font-size:.9rem;">
                <li>Semnătură: {{ $current['signed'] ? 'validă' : 'LIPSĂ (permis doar în dezvoltare)' }}</li>
                <li>Fișiere: {{ $current['summary']['changed'] }} modificate, {{ $current['summary']['new'] }} noi, {{ $current['summary']['removed'] }} eliminate</li>
                <li>Modificări ale bazei de date: {{ $current['has_migrations'] ? 'da' : 'nu' }}</li>
                <li style="word-break:break-all;">SHA-256 pachet: {{ $current['package_sha256'] }}</li>
            </ul>
            @if (filled($current['changelog']))
                <div style="margin-top:.75rem;padding:.75rem;border:1px solid rgba(127,127,127,.25);border-radius:.5rem;font-size:.85rem;max-height:18rem;overflow:auto;white-space:pre-wrap;">{{ $current['changelog'] }}</div>
            @endif
            @if ($canInstall)
                <div style="display:flex;gap:.75rem;margin-top:1rem;flex-wrap:wrap;">
                    {{ $this->installAction }}
                    <x-filament::button color="gray" wire:click="discard">Renunță la pachet</x-filament::button>
                </div>
            @endif
        </x-filament::section>
    @endif

    @if ($current && $current['status'] === 'running' && $canInstall)
        <x-filament::section>
            <x-slot name="heading">{{ $current['mode'] === 'rollback' ? 'Rollback în curs' : 'Actualizare în curs' }}: {{ $current['from_version'] }} → {{ $current['to_version'] }}</x-slot>
            <div
                wire:ignore
                x-data="{
                    id: @js($current['id']),
                    url: @js(route('platform.update.step')),
                    percent: 0, label: 'pornire…', log: [], status: 'running', mode: @js($current['mode']), error: null, failures: 0,
                    async run() {
                        while (this.status === 'running') {
                            try {
                                const response = await fetch(this.url, {
                                    method: 'POST', credentials: 'same-origin',
                                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                                    body: JSON.stringify({ id: this.id }),
                                });
                                // Signed out mid-run (e.g. a rollback restored the sessions table): retrying cannot help.
                                // The run resumes from this page after signing in again.
                                if (response.status === 401 || response.status === 419) { this.status = 'session'; break; }
                                if (! response.ok) { throw new Error('HTTP ' + response.status); }
                                const data = await response.json();
                                this.failures = 0;
                                this.percent = data.percent; this.label = data.label; this.log = data.log; this.status = data.status; this.mode = data.mode; this.error = data.error;
                            } catch (e) {
                                // Expected for a moment while files are being replaced: wait and retry.
                                this.failures++;
                                if (this.failures > 60) { this.status = 'unreachable'; break; }
                                await new Promise(r => setTimeout(r, 2500));
                            }
                        }
                        // The page around the runner (installed version, rollback candidate, history) was rendered before
                        // the run: load it again once the run has ended. A failed run stays on screen so the error can be read.
                        if (this.status === 'completed' || this.status === 'rolled_back') {
                            setTimeout(() => window.location.reload(), 2500);
                        }
                    },
                }"
                x-init="run()"
            >
                <p style="font-weight:600;" x-text="(mode === 'rollback' || label.startsWith('Rollback') ? '' : 'Actualizare: ') + label + ' (' + percent + '%)'"></p>
                <div role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="percent" style="height:.5rem;background:rgba(127,127,127,.2);border-radius:3px;overflow:hidden;margin:.5rem 0;">
                    <span style="display:block;height:100%;background:#2563eb;" :style="'width:' + percent + '%'"></span>
                </div>
                <p x-show="status === 'running'" style="font-size:.85rem;">Nu închideți această pagină.</p>
                <p x-show="status === 'completed'" style="color:#15803d;font-weight:600;"><span x-text="mode === 'rollback' ? 'Rollback încheiat cu succes.' : 'Actualizare încheiată cu succes.'"></span> Pagina se reîncarcă… <a href="" style="text-decoration:underline;">Reîncarcă acum</a></p>
                <p x-show="status === 'rolled_back'" style="color:#b45309;font-weight:600;">Actualizarea a eșuat și versiunea anterioară a fost readusă automat. Pagina se reîncarcă… <a href="" style="text-decoration:underline;">Reîncarcă acum</a></p>
                <p x-show="status === 'failed'" style="color:#b91c1c;font-weight:600;">Operațiunea a eșuat: <span x-text="error"></span> <a href="" style="text-decoration:underline;">Reîncarcă pagina</a></p>
                <p x-show="status === 'session'" style="color:#b45309;font-weight:600;">Sesiunea dvs. a expirat în timpul operațiunii. <a href="{{ filament()->getLoginUrl() }}" style="text-decoration:underline;">Autentificați-vă din nou</a> – operațiunea continuă din acest punct după redeschiderea paginii.</p>
                <p x-show="status === 'unreachable'" style="color:#b91c1c;font-weight:600;">Serverul nu mai răspunde. Reîncărcați pagina; dacă panoul nu pornește, folosiți rollback-ul de urgență (docs/UPDATE_SYSTEM_GUIDE.md).</p>
                <pre style="margin-top:.75rem;font-size:.75rem;max-height:16rem;overflow:auto;white-space:pre-wrap;" x-text="log.join('\n')"></pre>
            </div>
        </x-filament::section>
    @endif

    @if ($incoming && $canInstall && ! $current)
        <x-filament::section>
            <x-slot name="heading">Pachete copiate pe server</x-slot>
            <x-slot name="description">storage/app/private/updates/incoming</x-slot>
            @foreach ($incoming as $package)
                <div style="display:flex;gap:1rem;align-items:center;padding:.35rem 0;" wire:key="incoming-{{ md5($package['name']) }}">
                    <span style="word-break:break-all;">{{ $package['name'] }} ({{ number_format($package['size'] / 1048576, 1, ',', '.') }} MB)</span>
                    <x-filament::button size="xs" wire:click="stageIncoming({{ $loop->index }})">Verifică pachetul</x-filament::button>
                </div>
            @endforeach
        </x-filament::section>
    @endif

    @if ($canInstall)
        <x-filament::section>
            <x-slot name="heading">Rollback</x-slot>
            @if ($candidate && ! $current)
                <p style="font-size:.9rem;margin-bottom:.75rem;">Ultima actualizare ({{ $candidate['from_version'] }} → {{ $candidate['to_version'] }}) poate fi anulată: instantaneul fișierelor și al bazei de date este păstrat pe server.</p>
                {{ $this->rollbackAction }}
            @else
                <p style="font-size:.9rem;">Nu există o actualizare încheiată care să poată fi anulată.</p>
            @endif

            <div style="margin-top:1rem;padding-top:1rem;border-top:1px solid rgba(127,127,127,.2);">
                @if ($this->emergencyEnabled())
                    <p style="font-size:.9rem;color:#b45309;font-weight:600;">Rollback-ul de urgență (/emergency-rollback.php) este ACTIV. Dezactivați-l după ce ați verificat actualizarea.</p>
                    <x-filament::button color="gray" size="sm" wire:click="disableEmergency" style="margin-top:.5rem;">Dezactivează rollback-ul de urgență</x-filament::button>
                @else
                    <p style="font-size:.9rem;margin-bottom:.5rem;">Rollback-ul de urgență este dezactivat (implicit). Activați-l înaintea unei actualizări dacă doriți o cale de revenire independentă de panoul de administrare.</p>
                    {{ $this->enableEmergencyAction }}
                @endif
            </div>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Istoric actualizări</x-slot>
        @if ($history->isEmpty())
            <p>Nu a fost instalată încă nicio actualizare.</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
                    <thead><tr style="{{ $head }}"><th style="{{ $cell }}">Data</th><th style="{{ $cell }}">Versiuni</th><th style="{{ $cell }}">Stare</th><th style="{{ $cell }}">Operator</th><th style="{{ $cell }}">Jurnal</th></tr></thead>
                    <tbody>
                        @foreach ($history as $entry)
                            <tr style="{{ $row }}" wire:key="log-{{ $entry->id }}">
                                <td style="{{ $cell }}white-space:nowrap;">{{ $fmt($entry->started_at) }}</td>
                                <td style="{{ $cell }}white-space:nowrap;">{{ $entry->from_version }} → {{ $entry->to_version }}</td>
                                <td style="{{ $cell }}"><x-filament::badge :color="$entry->status->getColor()">{{ $entry->status->getLabel() }}</x-filament::badge></td>
                                <td style="{{ $cell }}">{{ $entry->performer?->name ?? '—' }}</td>
                                <td style="{{ $cell }}"><details><summary style="cursor:pointer;">Afișează</summary><pre style="font-size:.72rem;white-space:pre-wrap;max-height:14rem;overflow:auto;">{{ $entry->log }}</pre></details></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    @if (($changelog = $this->getChangelogHtml()) !== '')
        <x-filament::section collapsible collapsed>
            <x-slot name="heading">Jurnalul versiunilor (CHANGELOG)</x-slot>
            <div class="prose dark:prose-invert" style="font-size:.85rem;max-width:none;">{!! $changelog !!}</div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
