@extends('install.layout')
@section('title', 'Instalare')
@section('content')
    <h2>6. Instalare</h2>
    <p class="lead">Instalarea rulează în pași scurți. Dacă un pas eșuează, corectați problema afișată și apăsați din nou butonul – pașii deja încheiați nu se repetă.</p>

    <table class="checks">
        <tbody>
        @foreach ($tasks as $key => $task)
            <tr>
                <td>{{ $task['label'] }} @if ($task['note'])<div class="hint">{{ $task['note'] }}</div>@endif</td>
                <td>
                    @if ($task['done'])<span class="badge ok">Gata</span>
                    @elseif ($key === $next && $errors->any())<span class="badge fail">Eroare</span>
                    @elseif ($key === $next)<span class="badge warn">Urmează</span>
                    @else<span class="badge todo">În așteptare</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <form method="post" action="{{ route('install.store', 'run') }}" id="run-form">
        @csrf
        <div class="actions">
            <button type="submit" id="run-button">{{ $errors->any() ? 'Reîncearcă pasul' : ($next === array_key_first($tasks) ? 'Pornește instalarea' : 'Continuă instalarea') }}</button>
            <span class="hint" id="run-status" role="status"></span>
        </div>
    </form>
@endsection
@push('scripts')
    @if (! $errors->any() && $next !== null && $next !== array_key_first($tasks))
        <script nonce="{{ csp_nonce() }}">
            // Auto-continue with the next short step (the button remains as a no-JavaScript fallback).
            document.getElementById('run-status').textContent = 'Se lucrează… nu închideți pagina.';
            document.getElementById('run-button').disabled = true;
            setTimeout(function () { document.getElementById('run-form').submit(); }, 400);
        </script>
    @endif
@endpush
