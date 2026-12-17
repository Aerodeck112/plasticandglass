@extends('install.layout', ['step' => null])
@section('title', 'Cod de instalare')
@section('content')
    <h2>Cod de instalare</h2>
    <p class="lead">Pentru ca nimeni altcineva să nu poată instala aplicația în locul dumneavoastră, a fost generat un cod unic pe server.</p>

    <ol>
        <li>Deschideți <strong>cPanel → File Manager</strong>.</li>
        <li>Mergeți în directorul aplicației și deschideți fișierul <code>{{ $tokenPath }}</code> (click dreapta → <em>View</em>).</li>
        <li>Copiați codul din fișier și lipiți-l mai jos.</li>
    </ol>

    <form method="post" action="{{ route('install.token.verify') }}" autocomplete="off">
        @csrf
        <label for="token">Cod de instalare</label>
        <input type="text" id="token" name="token" required autofocus spellcheck="false" autocapitalize="off" inputmode="latin">
        <p class="hint">Codul are 40 de caractere (cifre și litere a–f). După 5 încercări greșite trebuie să așteptați un minut.</p>
        <div class="actions"><button type="submit">Continuă</button></div>
    </form>
@endsection
