@extends('install.layout')
@section('title', 'Bază de date')
@section('content')
    <h2>2. Bază de date</h2>
    <p class="lead">Creați mai întâi baza de date și utilizatorul în <strong>cPanel → MySQL Databases</strong> (adăugați utilizatorul la baza de date cu <em>ALL PRIVILEGES</em>), apoi completați datele de mai jos. Conexiunea este testată înainte de a continua.</p>

    <form method="post" action="{{ route('install.store', 'database') }}" autocomplete="off">
        @csrf
        @if ($allowSqlite)
            <label for="driver">Tip bază de date</label>
            <select id="driver" name="driver">
                <option value="mysql" @selected(old('driver', $db['driver'] ?? 'mysql') === 'mysql')>MySQL / MariaDB</option>
                <option value="sqlite" @selected(old('driver', $db['driver'] ?? 'mysql') === 'sqlite')>SQLite (doar dezvoltare locală)</option>
            </select>
            <p class="hint">Pentru SQLite completați doar „Nume bază de date” cu calea completă a fișierului.</p>
        @else
            <input type="hidden" name="driver" value="mysql">
        @endif

        <div class="row">
            <div>
                <label for="host">Gazdă (host)</label>
                <input type="text" id="host" name="host" value="{{ old('host', $db['host'] ?? 'localhost') }}">
                <p class="hint">Pe cPanel este aproape întotdeauna <code>localhost</code>.</p>
            </div>
            <div>
                <label for="port">Port</label>
                <input type="number" id="port" name="port" value="{{ old('port', $db['port'] ?? 3306) }}" min="1" max="65535">
            </div>
        </div>

        <label for="database">Nume bază de date</label>
        <input type="text" id="database" name="database" value="{{ old('database', $db['database'] ?? '') }}" required>
        <p class="hint">În cPanel are forma <code>cont_numebd</code>.</p>

        <div class="row">
            <div>
                <label for="username">Utilizator</label>
                <input type="text" id="username" name="username" value="{{ old('username', $db['username'] ?? '') }}">
            </div>
            <div>
                <label for="password">Parolă</label>
                <input type="password" id="password" name="password" autocomplete="new-password">
                @if (! empty($db['database']))
                    <input type="hidden" name="keep_password" value="1">
                    <p class="hint">Lăsați gol pentru a păstra parola introdusă anterior.</p>
                @endif
            </div>
        </div>

        <div class="actions"><button type="submit">Testează conexiunea și continuă</button></div>
    </form>
@endsection
