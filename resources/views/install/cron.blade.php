@extends('install.layout')
@section('title', 'Cron')
@section('content')
    <h2>7. Sarcini programate (cron)</h2>
    <p class="lead">Aplicația are nevoie de o singură sarcină cron care rulează <strong>în fiecare minut</strong>: trimite e-mailuri, remindere, face copiile de siguranță automate și procesează coada de lucru.</p>

    <h3>Varianta recomandată: cPanel → Cron Jobs</h3>
    <ol>
        <li>Deschideți <strong>cPanel → Cron Jobs</strong>.</li>
        <li>La „Common Settings” alegeți <strong>Once Per Minute (* * * * *)</strong>.</li>
        <li>În câmpul „Command” lipiți comanda de mai jos (fără cele cinci steluțe dacă le-ați ales deja din listă) și apăsați „Add New Cron Job”.</li>
    </ol>

    @foreach ($cron['lines'] as $i => $line)
        @if ($i === 0)
            <p><strong>Comanda propusă</strong> @if ($cron['binaries'][0]['detected'])(calea PHP a fost detectată pe acest server)@else(calea PHP nu a putut fi confirmată – dacă nu funcționează, încercați alternativele)@endif:</p>
            <pre><code>{{ $line }}</code></pre>
            <details>
                <summary>Alternative pentru calea PHP (dacă prima comandă nu funcționează)</summary>
        @else
                <pre><code>{{ $line }}</code></pre>
        @endif
    @endforeach
            </details>

    @if (! $procOpen)
        <div class="alert warn">Funcția <code>proc_open()</code> este dezactivată pe acest server, de aceea comanda folosește <code>platform:cron</code> (rulează sarcinile în același proces) în loc de <code>schedule:run</code>.</div>
    @else
        <p class="hint">Dacă furnizorul dezactivează ulterior <code>proc_open()</code>, înlocuiți <code>schedule:run</code> cu <code>platform:cron</code>: <code>{{ $cron['fallback_line'] }}</code></p>
    @endif

    @if ($cron['web_url'])
        <h3>Variantă de rezervă: cron prin web</h3>
        <p>Dacă găzduirea nu permite rularea PHP din cron, apelați în fiecare minut adresa secretă de mai jos (din cPanel Cron Jobs cu <code>curl</code>/<code>wget</code> sau dintr-un serviciu extern de tip „web cron”):</p>
        <pre><code>{{ $cron['web_url'] }}</code></pre>
        @foreach ($cron['web_lines'] as $line)
            <pre><code>{{ $line }}</code></pre>
        @endforeach
        <div class="alert warn"><strong>Notați această adresă acum.</strong> Din motive de securitate este afișată o singură dată (în baza de date se păstrează doar amprenta ei). O adresă nouă poate fi generată oricând din <em>Sistem → Stare sistem</em>.</div>
    @endif

    <form method="post" action="{{ route('install.store', 'cron') }}">
        @csrf
        <div class="actions"><button type="submit">Am configurat cron-ul – continuă</button></div>
        <p class="hint">Puteți continua și fără cron; pagina „Stare sistem” vă va avertiza până când prima rulare este înregistrată.</p>
    </form>
@endsection
