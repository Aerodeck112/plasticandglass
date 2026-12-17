{{-- Internal summary of a prospecting run (staff only). --}}
<!DOCTYPE html>
<html lang="ro">
<head><meta charset="utf-8"><title>{{ __('growth.runs.mail.heading') }}</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; color:#18181b; line-height:1.5;">
    <h2 style="margin:0 0 12px;">{{ __('growth.runs.mail.heading') }}</h2>
    <p>{{ __('growth.runs.mail.intro', ['date' => $run->finished_at?->format('d.m.Y H:i') ?? '–', 'trigger' => $run->trigger->label()]) }}</p>
    <table cellpadding="6" cellspacing="0" style="border-collapse:collapse;">
        @foreach (['created', 'duplicates_prospect', 'duplicates_customer', 'enriched', 'scored', 'proposals_ai', 'proposals_template', 'http_requests', 'ai_calls'] as $key)
            <tr>
                <td style="border:1px solid #e4e4e7;">{{ __('growth.runs.stats.'.$key) }}</td>
                <td style="border:1px solid #e4e4e7; text-align:right;"><strong>{{ (int) ($stats[$key] ?? 0) }}</strong></td>
            </tr>
        @endforeach
    </table>
    @if (! empty($stats['limits_hit']))
        <p><strong>{{ __('growth.runs.mail.limits') }}</strong>
            {{ implode('; ', array_map(fn ($l) => __('growth.runs.limits.'.$l), $stats['limits_hit'])) }}</p>
    @endif
    @if ($top !== [])
        <h3 style="margin:16px 0 8px;">{{ __('growth.runs.mail.top') }}</h3>
        <ol>
            @foreach ($top as $row)
                <li>{{ $row['company_name'] }} – {{ __('growth.runs.mail.score', ['score' => $row['score']]) }}@if (! empty($row['locality'])), {{ $row['locality'] }}@endif</li>
            @endforeach
        </ol>
    @endif
    <p style="color:#52525b;">{{ __('growth.runs.mail.footer') }}</p>
</body>
</html>
