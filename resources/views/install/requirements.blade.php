@extends('install.layout')
@section('title', 'Cerințe server')
@section('content')
    <h2>1. Cerințe server</h2>
    <p class="lead">Verificăm dacă găzduirea poate rula aplicația. Elementele marcate „avertisment” nu blochează instalarea.</p>

    <table class="checks">
        <thead><tr><th scope="col">Verificare</th><th scope="col">Valoare</th><th scope="col">Stare</th></tr></thead>
        <tbody>
        @foreach ($checks as $check)
            <tr>
                <td>
                    {{ $check['label'] }}
                    @if ($check['hint'])<div class="hint">{{ $check['hint'] }}</div>@endif
                </td>
                <td>{{ $check['value'] }}</td>
                <td><span class="badge {{ $check['status'] }}">{{ ['ok' => 'OK', 'warn' => 'Avertisment', 'fail' => 'Eroare'][$check['status']] }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <form method="post" action="{{ route('install.store', 'requirements') }}">
        @csrf
        <div class="actions">
            <button type="submit" @disabled(! $passes)>Continuă</button>
            <a class="btn secondary" href="{{ route('install.step', 'requirements') }}">Verifică din nou</a>
        </div>
    </form>
@endsection
