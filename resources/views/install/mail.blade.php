@extends('install.layout')
@section('title', 'E-mail (SMTP)')
@section('content')
    <h2>5. Trimiterea e-mailurilor (opțional)</h2>
    <p class="lead">Datele contului de e-mail creat în <strong>cPanel → Email Accounts</strong> (butonul „Connect Devices” afișează serverul și portul). Puteți sări peste acest pas și configura mai târziu din <em>Sistem → Setări</em>.</p>

    <form method="post" action="{{ route('install.store', 'mail') }}" autocomplete="off">
        @csrf
        <div class="row">
            <div>
                <label for="host">Server SMTP</label>
                <input type="text" id="host" name="host" value="{{ old('host', $mail['host'] ?? '') }}" placeholder="mail.domeniul-dvs.ro">
            </div>
            <div>
                <label for="port">Port</label>
                <input type="number" id="port" name="port" value="{{ old('port', $mail['port'] ?? 465) }}">
            </div>
            <div>
                <label for="encryption">Criptare</label>
                <select id="encryption" name="encryption">
                    @foreach (['ssl' => 'SSL/TLS (port 465)', 'tls' => 'STARTTLS (port 587)', 'none' => 'Fără (nerecomandat)'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('encryption', $mail['encryption'] ?? 'ssl') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="row">
            <div>
                <label for="username">Utilizator</label>
                <input type="text" id="username" name="username" value="{{ old('username', $mail['username'] ?? '') }}">
            </div>
            <div>
                <label for="password">Parolă</label>
                <input type="password" id="password" name="password" autocomplete="new-password">
                @if (! empty($mail['host']))
                    <input type="hidden" name="keep_password" value="1">
                    <p class="hint">Lăsați gol pentru a păstra parola introdusă anterior.</p>
                @endif
            </div>
        </div>
        <div class="row">
            <div>
                <label for="from_address">Adresă expeditor</label>
                <input type="email" id="from_address" name="from_address" value="{{ old('from_address', $mail['from_address'] ?? '') }}">
            </div>
            <div>
                <label for="from_name">Nume expeditor</label>
                <input type="text" id="from_name" name="from_name" value="{{ old('from_name', $mail['from_name'] ?? config('platform.name')) }}">
            </div>
        </div>
        <p class="hint">Parola SMTP este salvată criptat în baza de date.</p>

        <h3>Test de trimitere</h3>
        <label for="test_to">Trimite un mesaj de test către</label>
        <input type="email" id="test_to" name="test_to" value="{{ old('test_to') }}">

        <div class="actions">
            <button type="submit" name="action" value="save">Salvează și continuă</button>
            <button type="submit" class="secondary" formaction="{{ route('install.mail.test') }}">Trimite mesaj de test</button>
            <button type="submit" class="secondary" name="action" value="skip" formnovalidate>Sari peste acest pas</button>
        </div>
    </form>
@endsection
