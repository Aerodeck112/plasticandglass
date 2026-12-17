{{--
    Shared transactional e-mail layout (System module). Table based, inline-safe CSS, responsive.

    Usage:  @extends('emails.layouts.transactional')
            @section('content') … @endsection
    Optional variables: $preheader, $heading, $accent (hex), $footerNote.
    Optional sections:  'content' (required), 'footer_extra'.
    Company data comes only from settings('company.*'); empty values are hidden.
--}}
@php
    $accentCandidate = $accent ?? settings('site.brand_color', '#C8102E');
    $accent = is_string($accentCandidate) && preg_match('/^#[0-9A-Fa-f]{6}$/', $accentCandidate) ? $accentCandidate : '#C8102E';
    $graphite = '#1F2326';
    $companyName = settings('company.name', config('app.name'));
    $legalName = settings('company.legal_name');
    $addressLine = collect([settings('company.address'), settings('company.city'), settings('company.county'), settings('company.postal_code')])->filter()->implode(', ');
    $phone = settings('company.phone');
    $companyEmail = settings('company.email');
    $website = settings('company.website');
    $cui = settings('company.cui');
    $regCom = settings('company.reg_com');
    $legalLine = collect([$legalName, $cui ? 'CUI '.$cui : null, $regCom ? 'Reg. Com. '.$regCom : null])->filter()->implode(' · ');
    $footerText = settings('site.footer_text');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $heading ?? $companyName }}</title>
    <style>
        body { margin: 0; padding: 0; width: 100% !important; background-color: #F2F3F5; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table { border-collapse: collapse; mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        img { border: 0; outline: none; text-decoration: none; max-width: 100%; height: auto; }
        a { color: {{ $accent }}; }
        @media only screen and (max-width: 620px) {
            .pg-container { width: 100% !important; }
            .pg-pad { padding-left: 20px !important; padding-right: 20px !important; }
            .pg-btn a { display: block !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#F2F3F5;">
@if (! empty($preheader))
    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">{{ $preheader }}</div>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F2F3F5;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" class="pg-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;">
                <tr>
                    <td class="pg-pad" style="background-color:{{ $graphite }};padding:22px 32px;border-top:4px solid {{ $accent }};border-radius:6px 6px 0 0;">
                        <span style="font-family:Arial,Helvetica,sans-serif;font-size:20px;line-height:26px;font-weight:bold;color:#FFFFFF;letter-spacing:0.3px;">{{ $companyName }}</span>
                    </td>
                </tr>
                <tr>
                    <td class="pg-pad" style="background-color:#FFFFFF;padding:32px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:24px;color:#2B2F33;">
                        @if (! empty($heading))
                            <h1 style="margin:0 0 16px 0;font-family:Arial,Helvetica,sans-serif;font-size:22px;line-height:30px;font-weight:bold;color:{{ $graphite }};">{{ $heading }}</h1>
                        @endif
                        @yield('content')
                    </td>
                </tr>
                <tr>
                    <td class="pg-pad" style="background-color:#FFFFFF;padding:0 32px 28px 32px;border-radius:0 0 6px 6px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr><td style="border-top:1px solid #E3E5E8;font-size:0;line-height:0;height:1px;">&nbsp;</td></tr>
                        </table>
                        <p style="margin:18px 0 0 0;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:19px;color:#6B7178;">
                            <strong style="color:#2B2F33;">{{ $companyName }}</strong>
                            @if ($addressLine !== '')<br>{{ $addressLine }}@endif
                            @if (filled($phone))<br>{{ __('system.mail.layout.phone') }}: <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" style="color:#6B7178;text-decoration:none;">{{ $phone }}</a>@endif
                            @if (filled($companyEmail))<br>{{ __('system.mail.layout.email') }}: <a href="mailto:{{ $companyEmail }}" style="color:#6B7178;text-decoration:none;">{{ $companyEmail }}</a>@endif
                            @if (filled($website))<br><a href="{{ $website }}" style="color:{{ $accent }};text-decoration:none;">{{ preg_replace('#^https?://#', '', rtrim($website, '/')) }}</a>@endif
                        </p>
                        @if ($legalLine !== '')
                            <p style="margin:10px 0 0 0;font-family:Arial,Helvetica,sans-serif;font-size:11px;line-height:17px;color:#8A9097;">{{ $legalLine }}</p>
                        @endif
                        @if (filled($footerNote ?? null) || filled($footerText))
                            <p style="margin:10px 0 0 0;font-family:Arial,Helvetica,sans-serif;font-size:11px;line-height:17px;color:#8A9097;">{{ $footerNote ?? $footerText }}</p>
                        @endif
                        @hasSection('footer_extra')
                            <div style="margin:10px 0 0 0;font-family:Arial,Helvetica,sans-serif;font-size:11px;line-height:17px;color:#8A9097;">@yield('footer_extra')</div>
                        @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
