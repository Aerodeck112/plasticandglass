<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $company }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#111827;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;border-top:4px solid #d97706;">
                <tr><td style="padding:24px 28px 8px;font-size:18px;font-weight:bold;">{{ $company }}</td></tr>
                <tr><td style="padding:8px 28px 24px;font-size:15px;line-height:1.6;">@yield('content')</td></tr>
                <tr><td style="padding:16px 28px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;">
                    {{ __('crm.mail.regards') }}<br>{{ $company }}
                    @php $footer = array_filter([settings('company.phone'), settings('company.email'), settings('company.website')], fn ($v) => is_string($v) && trim($v) !== ''); @endphp
                    @if ($footer)<br>{{ implode(' · ', $footer) }}@endif
                </td></tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
