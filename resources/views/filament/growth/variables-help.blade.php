<div>
    @include('filament.growth.partials.styles')
    <p class="gr-muted"><strong>Variabile disponibile</strong> (se scriu exact așa în subiect și în conținut):</p>
    <ul class="gr-list">
        @foreach ($variables as $name => $description)
            <li><code>{{ '{{'.$name.'}'.'}' }}</code> <span class="gr-muted">{{ $description }}</span></li>
        @endforeach
    </ul>
</div>
