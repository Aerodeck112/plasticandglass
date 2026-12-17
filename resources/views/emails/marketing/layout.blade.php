{{--
    Responsive base layout of every marketing e-mail.
    $body is staff-authored HTML that was already merged by the strict placeholder renderer and sanitised
    (App\Services\EmailMarketing\CampaignContentBuilder) – user content is never compiled as Blade.
    The footer (sender identity + unsubscribe link) is mandatory and cannot be removed from a campaign.
--}}
<!DOCTYPE html>
<html lang="ro" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="color-scheme" content="light">
    <title>{{ $subject }}</title>
    <style>
        body { margin:0; padding:0; background:#f4f4f5; -webkit-text-size-adjust:100%; }
        table { border-collapse:collapse; }
        img { max-width:100%; height:auto; border:0; }
        .container { width:100%; max-width:600px; }
        .content { padding:32px; font-family:Arial, Helvetica, sans-serif; font-size:16px; line-height:1.6; color:#18181b; }
        .content h1, .content h2, .content h3 { line-height:1.3; color:#18181b; }
        .content a { color:#b45309; }
        .footer { padding:20px 32px; font-family:Arial, Helvetica, sans-serif; font-size:12px; line-height:1.5; color:#52525b; }
        .footer a { color:#52525b; text-decoration:underline; }
        @media (max-width:620px) { .content { padding:20px !important; } .footer { padding:16px 20px !important; } }
    </style>
</head>
<body>
@if (filled($preheader))
    <div style="display:none; max-height:0; overflow:hidden; opacity:0; color:transparent;">{{ $preheader }}</div>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" class="container" cellpadding="0" cellspacing="0" style="background:#ffffff; border-radius:8px;">
                <tr>
                    <td class="content">{!! $body !!}</td>
                </tr>
            </table>
            <table role="presentation" class="container" cellpadding="0" cellspacing="0">
                <tr>
                    <td class="footer">
                        @if (filled($identity['legal_name'] ?? null) || filled($identity['name'] ?? null))
                            <strong>{{ $identity['legal_name'] ?: $identity['name'] }}</strong><br>
                        @endif
                        @if (filled($identity['address'] ?? null)){{ $identity['address'] }}<br>@endif
                        @if (filled($identity['cui'] ?? null))CUI {{ $identity['cui'] }}<br>@endif
                        @if (filled($identity['phone'] ?? null)){{ $identity['phone'] }}@endif
                        @if (filled($identity['phone'] ?? null) && filled($identity['email'] ?? null)) · @endif
                        @if (filled($identity['email'] ?? null)){{ $identity['email'] }}@endif
                        <br><br>
                        {{ __('growth.unsubscribe.footer_reason') }}
                        <a href="{{ $unsubscribeUrl }}">{{ __('growth.unsubscribe.footer_link') }}</a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
@if (filled($pixelUrl))<img src="{{ $pixelUrl }}" width="1" height="1" alt="" style="display:block; width:1px; height:1px;">@endif
</body>
</html>
