{{-- Human readable personal-data report (HTML file in the export ZIP and source of the PDF). Self-contained, no external assets. --}}
@php
    $render = function ($value) use (&$render) {
        if (is_bool($value)) {
            return $value ? 'da' : 'nu';
        }

        if ($value === null || $value === '' || $value === []) {
            return '–';
        }

        if (is_array($value)) {
            $parts = [];

            foreach ($value as $k => $v) {
                $parts[] = (is_int($k) ? '' : $k.': ').(is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $render($v));
            }

            return implode('; ', $parts);
        }

        return (string) $value;
    };
    $label = fn (string $key): string => ($t = __('system.gdpr.export.fields.'.$key)) === 'system.gdpr.export.fields.'.$key ? str_replace('_', ' ', $key) : $t;
@endphp
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <title>{{ __('system.gdpr.export.title') }}</title>
    <style>
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 11px; color: #1f2326; line-height: 1.45; }
        h1 { font-size: 18px; margin: 0 0 4px 0; }
        h2 { font-size: 14px; margin: 18px 0 6px 0; padding-bottom: 3px; border-bottom: 2px solid #1f2326; }
        h3 { font-size: 11px; margin: 10px 0 3px 0; color: #4b5157; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        td, th { border: 1px solid #c9ccd1; padding: 3px 5px; vertical-align: top; text-align: left; word-wrap: break-word; }
        th { width: 30%; background: #f2f3f5; font-weight: bold; }
        .meta { color: #4b5157; margin: 0 0 2px 0; }
    </style>
</head>
<body>
    <h1>{{ __('system.gdpr.export.title') }}</h1>
    <p class="meta">{{ __('system.gdpr.export.generated', ['date' => \Illuminate\Support\Carbon::parse($data['generated_at'])->timezone(config('app.timezone'))->format('d.m.Y H:i')]) }}</p>
    @if (! empty($data['controller']['name']))
        <p class="meta">{{ __('system.gdpr.export.controller') }}: {{ $data['controller']['name'] }}@if (! empty($data['controller']['contact'])) – {{ $data['controller']['contact'] }}@endif</p>
    @endif
    <p class="meta">{{ __('system.gdpr.export.note') }}</p>

    @forelse ($sections as $key => $section)
        <h2>{{ $section['label'] }} @if ($key !== 'customer')({{ count($section['rows']) }})@endif</h2>
        @foreach ($section['rows'] as $index => $entry)
            @if (count($section['rows']) > 1)
                <h3>#{{ $index + 1 }}</h3>
            @endif
            <table>
                @foreach ($entry as $field => $value)
                    @if (in_array($field, ['items', 'messages'], true) && is_array($value))
                        <tr>
                            <th>{{ $label($field) }}</th>
                            <td>
                                @forelse ($value as $child)
                                    <div>• {{ $render($child) }}</div>
                                @empty
                                    –
                                @endforelse
                            </td>
                        </tr>
                    @else
                        <tr><th>{{ $label($field) }}</th><td>{{ $render($value) }}</td></tr>
                    @endif
                @endforeach
            </table>
        @endforeach
    @empty
        <p>{{ __('system.gdpr.export.empty') }}</p>
    @endforelse
</body>
</html>
