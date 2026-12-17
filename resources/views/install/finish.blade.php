@extends('install.layout')
@section('title', 'Verificare finală')
@section('content')
    <h2>8. Verificare finală</h2>
    <p class="lead">Ultimele verificări înainte de blocarea programului de instalare.</p>

    <table class="checks">
        <tbody>
        @foreach ($checks as $check)
            <tr>
                <td>{{ $check['label'] }}<div class="hint">{{ $check['value'] }}</div></td>
                <td><span class="badge {{ $check['status'] }}">{{ ['ok' => 'OK', 'warn' => 'Avertisment', 'fail' => 'Eroare'][$check['status']] }}</span></td>
            </tr>
        @endforeach
            <tr>
                <td>Test din browser: <code>/.env</code> nu este accesibil<div class="hint" id="probe-value">se verifică…</div></td>
                <td><span class="badge todo" id="probe-badge">…</span></td>
            </tr>
        </tbody>
    </table>

    <form method="post" action="{{ route('install.store', 'finish') }}">
        @csrf
        <div class="actions">
            <button type="submit">Finalizează și blochează instalarea</button>
            <a class="btn secondary" href="{{ route('install.step', 'finish') }}">Verifică din nou</a>
        </div>
    </form>
@endsection
@push('scripts')
    <script nonce="{{ csp_nonce() }}">
        // Second opinion from the visitor's side: the browser asks for /.env exactly like an attacker would.
        (function () {
            var badge = document.getElementById('probe-badge'), value = document.getElementById('probe-value');
            fetch('/.env', { cache: 'no-store', credentials: 'omit', redirect: 'manual' }).then(function (response) {
                return response.status === 200 ? response.text().then(function (body) { return body.indexOf('APP_KEY=') !== -1; }) : false;
            }).then(function (exposed) {
                badge.className = 'badge ' + (exposed ? 'fail' : 'ok');
                badge.textContent = exposed ? 'Eroare' : 'OK';
                value.textContent = exposed ? 'ATENȚIE: fișierul .env este public! Corectați rădăcina web (vedeți documentația) înainte de a folosi site-ul.' : 'serverul refuză accesul (corect)';
            }).catch(function () { badge.className = 'badge warn'; badge.textContent = 'Avertisment'; value.textContent = 'testul nu a putut fi efectuat'; });
        })();
    </script>
@endpush
