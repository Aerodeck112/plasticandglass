@extends('install.layout')
@section('title', 'Administrator')
@section('content')
    <h2>4. Administratorul principal</h2>
    <p class="lead">Acest cont primește rolul <strong>Super Administrator</strong> (acces complet, inclusiv actualizări și restaurări).</p>

    <form method="post" action="{{ route('install.store', 'admin') }}" autocomplete="off">
        @csrf
        <label for="name">Nume și prenume</label>
        <input type="text" id="name" name="name" value="{{ old('name', $admin['name'] ?? '') }}" required>

        <label for="email">E-mail (folosit la autentificare)</label>
        <input type="email" id="email" name="email" value="{{ old('email', $admin['email'] ?? '') }}" required>

        <div class="row">
            <div>
                <label for="password">Parolă</label>
                <input type="password" id="password" name="password" required minlength="12" autocomplete="new-password">
            </div>
            <div>
                <label for="password_confirmation">Confirmă parola</label>
                <input type="password" id="password_confirmation" name="password_confirmation" required minlength="12" autocomplete="new-password">
            </div>
        </div>
        <p class="hint">Minimum 12 caractere, cu litere mari, litere mici și cifre. Parola este stocată doar sub formă de hash.</p>

        <div class="actions"><button type="submit">Continuă</button></div>
    </form>
@endsection
