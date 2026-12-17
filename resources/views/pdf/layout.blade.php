<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        /* DejaVu Sans ships with dompdf and covers Romanian diacritics (ș ț ă î â). */
        @page { margin: 26mm 16mm 20mm 16mm; }
        * { font-family: "DejaVu Sans", sans-serif; }
        body { font-size: 9.5pt; color: #1f2937; line-height: 1.4; }
        header { position: fixed; top: -20mm; left: 0; right: 0; height: 16mm; border-bottom: 1.5pt solid #d97706; }
        footer { position: fixed; bottom: -14mm; left: 0; right: 0; height: 10mm; font-size: 7.5pt; color: #6b7280; border-top: .5pt solid #d1d5db; padding-top: 2mm; }
        footer .page:after { content: counter(page); }
        .brand { font-size: 15pt; font-weight: bold; color: #111827; }
        .brand-sub { font-size: 7.5pt; color: #6b7280; }
        h1 { font-size: 15pt; margin: 0 0 1mm; color: #111827; letter-spacing: .5pt; }
        h2 { font-size: 10.5pt; margin: 6mm 0 2mm; color: #111827; border-bottom: .5pt solid #d1d5db; padding-bottom: 1mm; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { vertical-align: top; padding: 0; }
        .box { border: .5pt solid #d1d5db; padding: 3mm; }
        .label { font-size: 7.5pt; text-transform: uppercase; color: #6b7280; letter-spacing: .4pt; }
        .items th { background: #f3f4f6; font-size: 8pt; text-align: left; padding: 2mm; border-bottom: .75pt solid #9ca3af; }
        .items td { padding: 2mm; border-bottom: .5pt solid #e5e7eb; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .totals { width: 80mm; margin-left: auto; margin-top: 4mm; }
        .totals td { padding: 1.2mm 2mm; }
        .totals .grand td { font-size: 11.5pt; font-weight: bold; border-top: 1pt solid #111827; }
        .muted { color: #6b7280; }
        .small { font-size: 8pt; }
        .pre { white-space: pre-wrap; }
        .sign td { width: 50%; padding-top: 14mm; font-size: 8.5pt; }
        .sign .line { border-top: .5pt solid #6b7280; width: 60mm; padding-top: 1mm; }
        .check { display: inline-block; width: 3.2mm; height: 3.2mm; border: .6pt solid #374151; text-align: center; font-size: 7pt; line-height: 3.2mm; }
    </style>
</head>
<body>
<header>
    <table>
        <tr>
            <td>
                <div class="brand">{{ $company['name'] ?? config('platform.name') }}</div>
                @if (! empty($company['legal_name']))<div class="brand-sub">{{ $company['legal_name'] }}</div>@endif
            </td>
            <td class="num brand-sub">
                @php $ids = array_filter([
                    ! empty($company['cui']) ? __('crm.pdf.cui').': '.$company['cui'] : null,
                    ! empty($company['reg_com']) ? __('crm.pdf.reg_com').': '.$company['reg_com'] : null,
                ]); @endphp
                @if ($ids){{ implode(' · ', $ids) }}<br>@endif
                @php $address = implode(', ', array_filter([$company['address'] ?? null, $company['city'] ?? null, $company['county'] ?? null])); @endphp
                @if ($address){{ $address }}<br>@endif
                @php $contact = array_filter([
                    ! empty($company['phone']) ? __('crm.pdf.phone').': '.$company['phone'] : null,
                    ! empty($company['email']) ? $company['email'] : null,
                ]); @endphp
                @if ($contact){{ implode(' · ', $contact) }}@endif
            </td>
        </tr>
    </table>
</header>
<footer>
    <table>
        <tr>
            <td>
                @php $bank = array_filter([
                    ! empty($company['iban']) ? __('crm.pdf.iban').': '.$company['iban'] : null,
                    ! empty($company['bank_name']) ? __('crm.pdf.bank').': '.$company['bank_name'] : null,
                    $company['website'] ?? null,
                ]); @endphp
                {{ implode(' · ', $bank) }}
            </td>
            <td class="num">{{ __('crm.pdf.generated', ['date' => now()->format('d.m.Y H:i')]) }} · {{ __('crm.pdf.page') }} <span class="page"></span></td>
        </tr>
    </table>
</footer>
<main>
    @yield('content')
</main>
</body>
</html>
