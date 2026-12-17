@php($report = $this->dnsReport)
@if (is_array($report))
    <x-filament::section>
        <x-slot name="heading">{{ __('system.mail.dns.heading', ['domain' => $report['domain']]) }}</x-slot>

        @if (! $report['available'])
            <p>{{ __('system.mail.dns.unavailable') }}</p>
        @else
            <div style="display:grid;gap:1.25rem;">
                @foreach (['spf', 'dkim', 'dmarc'] as $type)
                    @php($entry = $report[$type])
                    <div>
                        <div style="display:flex;gap:.5rem;align-items:center;font-weight:600;">
                            <span>{{ strtoupper($type) }}</span>
                            <x-filament::badge :color="$entry['status'] === 'ok' ? 'success' : ($entry['status'] === 'multiple' ? 'warning' : 'danger')">
                                {{ __('system.mail.dns.status.'.$entry['status']) }}
                            </x-filament::badge>
                            @if ($type === 'dkim' && ! empty($entry['selector']))
                                <span style="font-weight:400;">{{ __('system.mail.dns.selector', ['selector' => $entry['selector']]) }}</span>
                            @endif
                        </div>
                        @foreach ($entry['records'] as $record)
                            <pre style="white-space:pre-wrap;word-break:break-all;font-size:.8rem;margin:.4rem 0 0 0;padding:.5rem;border-radius:.375rem;background:rgba(127,127,127,.12);">{{ $record }}</pre>
                        @endforeach
                        @if ($entry['status'] !== 'ok')
                            <p style="margin:.4rem 0 0 0;font-size:.875rem;">{{ __('system.mail.dns.help.'.$type.'.'.$entry['status'], ['domain' => $report['domain'], 'selectors' => implode(', ', $entry['checked'] ?? [])]) }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        <div style="margin-top:1.25rem;font-size:.875rem;">
            <strong>{{ __('system.mail.dns.setup_heading') }}</strong>
            <ol style="list-style:decimal;padding-left:1.25rem;margin-top:.4rem;display:grid;gap:.3rem;">
                @foreach ((array) __('system.mail.dns.setup_steps') as $step)
                    <li>{{ str_replace(':domain', $report['domain'], $step) }}</li>
                @endforeach
            </ol>
        </div>
    </x-filament::section>
@endif
