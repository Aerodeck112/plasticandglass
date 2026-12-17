{{-- Fallback layout, used only when the shared emails.layouts.transactional view is not available. --}}
<!DOCTYPE html>
<html lang="ro">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $heading ?? settings('company.name', config('app.name')) }}</title></head>
<body style="margin:0;padding:24px;background:#F2F3F5;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:24px;color:#2B2F33;">
<div style="max-width:600px;margin:0 auto;background:#FFFFFF;padding:28px;border-top:4px solid #C8102E;">
    <p style="margin:0 0 18px 0;font-size:20px;font-weight:bold;">{{ settings('company.name', config('app.name')) }}</p>
    @if (! empty($heading))<h1 style="margin:0 0 16px 0;font-size:22px;line-height:30px;">{{ $heading }}</h1>@endif
    @yield('content')
</div>
</body>
</html>
