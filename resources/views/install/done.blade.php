@extends('install.layout', ['step' => null])
@section('title', 'Instalare încheiată')
@section('content')
    <h2>Instalarea s-a încheiat</h2>
    <div class="alert ok" role="status">Aplicația este instalată, iar programul de instalare a fost blocat (fișierul <code>storage/app/installed.lock</code>). Codul de instalare a fost șters.</div>

    <p>Vă puteți autentifica în panoul de administrare cu adresa <strong>{{ $email }}</strong> și parola aleasă la pasul 4.</p>

    <h3>Ce urmează</h3>
    <ul>
        <li>Completați datele firmei în <em>Sistem → Setări</em> (site-ul public afișează doar ce completați).</li>
        <li>Activați autentificarea în doi pași din profilul dumneavoastră.</li>
        <li>Setați o parolă de criptare și programarea copiilor de siguranță în <em>Sistem → Backup</em>.</li>
        <li>Verificați în <em>Sistem → Stare sistem</em> că cron-ul rulează.</li>
    </ul>

    <div class="actions"><a class="btn" href="{{ rtrim($url, '/') }}/admin/login">Deschide panoul de administrare</a></div>
@endsection
