{{-- Bulletproof button. Variables: $url, $label, optional $accent. --}}
@php
    $buttonAccentCandidate = $accent ?? settings('site.brand_color', '#C8102E');
    $buttonAccent = is_string($buttonAccentCandidate) && preg_match('/^#[0-9A-Fa-f]{6}$/', $buttonAccentCandidate) ? $buttonAccentCandidate : '#C8102E';
@endphp
<table role="presentation" class="pg-btn" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;">
    <tr>
        <td align="center" bgcolor="{{ $buttonAccent }}" style="background-color:{{ $buttonAccent }};border-radius:4px;">
            <a href="{{ $url }}" target="_blank" rel="noopener" style="display:inline-block;padding:13px 28px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:20px;font-weight:bold;color:#FFFFFF;text-decoration:none;border-radius:4px;">{{ $label }}</a>
        </td>
    </tr>
</table>
