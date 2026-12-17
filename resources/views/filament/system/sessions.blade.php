<x-filament-panels::page>
    @php($sessions = $this->getSessions())

    @unless ($this->isSupported())
        <x-filament::section>
            <p>{{ __('system.sessions.unsupported') }}</p>
        </x-filament::section>
    @else
        <x-filament::section>
            <x-slot name="heading">{{ __('system.sessions.heading') }}</x-slot>
            <x-slot name="description">{{ $this->isOwn() ? __('system.sessions.own_description') : __('system.sessions.description') }}</x-slot>

            @if ($sessions->isEmpty())
                <p>{{ __('system.sessions.empty') }}</p>
            @else
                <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;font-size:.875rem;">
                        <thead>
                            <tr style="text-align:left;border-bottom:1px solid rgba(127,127,127,.3);">
                                <th style="padding:.5rem;">{{ __('system.sessions.columns.device') }}</th>
                                <th style="padding:.5rem;">{{ __('system.sessions.columns.ip') }}</th>
                                <th style="padding:.5rem;">{{ __('system.sessions.columns.last_activity') }}</th>
                                <th style="padding:.5rem;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sessions as $session)
                                <tr wire:key="session-{{ $session['key'] }}" style="border-bottom:1px solid rgba(127,127,127,.15);">
                                    <td style="padding:.5rem;">
                                        <div style="font-weight:600;">{{ $session['device'] }}</div>
                                        <div style="opacity:.7;font-size:.75rem;word-break:break-all;">{{ \Illuminate\Support\Str::limit((string) $session['user_agent'], 140) }}</div>
                                    </td>
                                    <td style="padding:.5rem;white-space:nowrap;">{{ $session['ip'] ?? '–' }}</td>
                                    <td style="padding:.5rem;white-space:nowrap;">{{ $session['last_activity']->format('d.m.Y H:i') }}</td>
                                    <td style="padding:.5rem;text-align:right;white-space:nowrap;">
                                        @if ($session['is_current'])
                                            <x-filament::badge color="success">{{ __('system.sessions.current') }}</x-filament::badge>
                                        @else
                                            <x-filament::button size="sm" color="danger" outlined
                                                wire:click="revoke('{{ $session['key'] }}')"
                                                wire:confirm="{{ __('system.sessions.confirm_revoke') }}">
                                                {{ __('system.sessions.revoke') }}
                                            </x-filament::button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div style="margin-top:1rem;">
                    <x-filament::button color="danger" wire:click="revokeAll" wire:confirm="{{ $this->isOwn() ? __('system.sessions.confirm_revoke_others') : __('system.sessions.confirm_revoke_all') }}">
                        {{ $this->isOwn() ? __('system.sessions.revoke_others') : __('system.sessions.revoke_all') }}
                    </x-filament::button>
                </div>
            @endif
        </x-filament::section>
    @endunless
</x-filament-panels::page>
