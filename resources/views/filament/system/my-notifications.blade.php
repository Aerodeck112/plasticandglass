<x-filament-panels::page>
    @php($notifications = $this->getNotifications())

    <div style="display:flex;gap:.5rem;align-items:center;">
        <x-filament::button size="sm" :color="$filter === 'all' ? 'primary' : 'gray'" wire:click="$set('filter', 'all')">{{ __('system.notifications.filter_all') }}</x-filament::button>
        <x-filament::button size="sm" :color="$filter === 'unread' ? 'primary' : 'gray'" wire:click="$set('filter', 'unread')">
            {{ __('system.notifications.filter_unread') }} ({{ $this->getUnreadCount() }})
        </x-filament::button>
    </div>

    <x-filament::section>
        @if ($notifications->isEmpty())
            <p>{{ $filter === 'unread' ? __('system.notifications.empty_unread') : __('system.notifications.empty') }}</p>
        @else
            <ul style="display:grid;gap:0;">
                @foreach ($notifications as $notification)
                    @php($item = $this->present($notification))
                    <li wire:key="notification-{{ $notification->id }}" style="display:flex;gap:1rem;justify-content:space-between;align-items:flex-start;padding:.85rem 0;border-bottom:1px solid rgba(127,127,127,.18);">
                        <div style="min-width:0;">
                            <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;">
                                @if ($notification->read_at === null)
                                    <x-filament::badge color="warning">{{ __('system.notifications.unread') }}</x-filament::badge>
                                @endif
                                <span style="font-weight:{{ $notification->read_at === null ? '700' : '500' }};">{{ $item['title'] }}</span>
                            </div>
                            @if ($item['body'])
                                <div style="margin-top:.25rem;font-size:.875rem;opacity:.85;">{{ $item['body'] }}</div>
                            @endif
                            <div style="margin-top:.25rem;font-size:.75rem;opacity:.6;">
                                {{ $notification->created_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
                                @if ($item['url'])
                                    · <a href="{{ $item['url'] }}" style="text-decoration:underline;">{{ __('system.notifications.open') }}</a>
                                @endif
                            </div>
                        </div>
                        <div style="display:flex;gap:.4rem;flex-shrink:0;">
                            @if ($notification->read_at === null)
                                <x-filament::button size="xs" color="gray" wire:click="markRead('{{ $notification->id }}')">{{ __('system.notifications.mark_read') }}</x-filament::button>
                            @else
                                <x-filament::button size="xs" color="gray" outlined wire:click="markUnread('{{ $notification->id }}')">{{ __('system.notifications.mark_unread') }}</x-filament::button>
                            @endif
                            <x-filament::button size="xs" color="danger" outlined wire:click="remove('{{ $notification->id }}')" wire:confirm="{{ __('system.notifications.confirm_delete') }}">{{ __('system.notifications.delete') }}</x-filament::button>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div style="margin-top:1rem;">
                <x-filament::pagination :paginator="$notifications" />
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
