@extends('install.layout')
@section('title', 'Adresă și fus orar')
@section('content')
    <h2>3. Adresa site-ului și fusul orar</h2>
    <p class="lead">Adresa a fost detectată automat din browser. Ea decide și adresa canonică (cu sau fără „www”).</p>

    @if (! $isSecure && $httpsAvailable)
        <div class="alert warn">Accesați instalarea prin <strong>http://</strong>, dar site-ul răspunde și prin HTTPS. Recomandat: folosiți mai jos adresa cu <code>https://</code>.</div>
    @elseif (! $isSecure)
        <div class="alert warn">Site-ul nu este servit prin HTTPS. Activați certificatul gratuit din <strong>cPanel → SSL/TLS Status → Run AutoSSL</strong>, apoi folosiți adresa cu <code>https://</code>. Puteți continua și acum, dar parolele vor circula necriptat.</div>
    @else
        <div class="alert ok">Conexiune HTTPS activă.</div>
    @endif

    <form method="post" action="{{ route('install.store', 'site') }}">
        @csrf
        <label for="name">Numele site-ului</label>
        <input type="text" id="name" name="name" value="{{ old('name', $site['name']) }}" required maxlength="80">

        <label for="url">Adresa site-ului (URL)</label>
        <input type="url" id="url" name="url" value="{{ old('url', $site['url']) }}" required>
        <p class="hint">Detectat: <code>{{ $detected }}</code>. Fără „/” la final.</p>

        <label for="timezone">Fus orar</label>
        <select id="timezone" name="timezone">
            @foreach ($timezones as $tz)
                <option value="{{ $tz }}" @selected(old('timezone', $site['timezone']) === $tz)>{{ $tz }}</option>
            @endforeach
        </select>

        @if ($hasContentSeeder)
            <div class="check-row">
                <input type="checkbox" id="import_content" name="import_content" value="1" @checked(old('import_content', $site['import_content'] ?? true))>
                <label for="import_content">Importă conținutul inițial al site-ului (pagini, servicii, meniuri pregătite din site-ul existent)</label>
            </div>
        @endif

        <div class="actions"><button type="submit">Continuă</button></div>
    </form>
@endsection
