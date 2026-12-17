<div style="display:grid;gap:1rem;font-size:.875rem;">
    <dl style="display:grid;grid-template-columns:max-content 1fr;gap:.25rem 1rem;">
        <dt style="opacity:.7;">{{ __('system.audit.fields.date') }}</dt><dd>{{ $log->created_at?->format('d.m.Y H:i:s') }}</dd>
        <dt style="opacity:.7;">{{ __('system.audit.fields.user') }}</dt><dd>{{ $log->user?->name ?? __('system.audit.fields.system') }}</dd>
        <dt style="opacity:.7;">{{ __('system.audit.fields.action') }}</dt><dd><code>{{ $log->action }}</code></dd>
        <dt style="opacity:.7;">{{ __('system.audit.fields.subject') }}</dt><dd>{{ \App\Services\System\AuditPresenter::subjectLabel($log->subject_type, $log->subject_id) }}</dd>
        <dt style="opacity:.7;">IP</dt><dd>{{ $log->ip ?? '–' }}</dd>
        <dt style="opacity:.7;">{{ __('system.audit.fields.user_agent') }}</dt><dd style="word-break:break-all;">{{ $log->user_agent ?? '–' }}</dd>
    </dl>

    @if ($rows !== [])
        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;">
                <thead>
                    <tr style="text-align:left;border-bottom:1px solid rgba(127,127,127,.3);">
                        <th style="padding:.4rem;">{{ __('system.audit.fields.field') }}</th>
                        <th style="padding:.4rem;">{{ __('system.audit.fields.old') }}</th>
                        <th style="padding:.4rem;">{{ __('system.audit.fields.new') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr style="border-bottom:1px solid rgba(127,127,127,.15);vertical-align:top;">
                            <td style="padding:.4rem;font-weight:600;white-space:nowrap;">{{ $row['field'] }}</td>
                            <td style="padding:.4rem;word-break:break-word;{{ $row['changed'] && $row['old'] !== '' ? 'background:rgba(220,38,38,.12);' : '' }}">{{ $row['old'] !== '' ? $row['old'] : '–' }}</td>
                            <td style="padding:.4rem;word-break:break-word;{{ $row['changed'] && $row['new'] !== '' ? 'background:rgba(22,163,74,.14);' : '' }}">{{ $row['new'] !== '' ? $row['new'] : '–' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($meta !== [])
        <div>
            <div style="font-weight:600;margin-bottom:.25rem;">{{ __('system.audit.fields.meta') }}</div>
            <dl style="display:grid;grid-template-columns:max-content 1fr;gap:.25rem 1rem;">
                @foreach ($meta as $key => $value)
                    <dt style="opacity:.7;">{{ $key }}</dt><dd style="word-break:break-word;">{{ $value !== '' ? $value : '–' }}</dd>
                @endforeach
            </dl>
        </div>
    @endif

    @if ($rows === [] && $meta === [])
        <p style="opacity:.7;">{{ __('system.audit.no_details') }}</p>
    @endif
</div>
