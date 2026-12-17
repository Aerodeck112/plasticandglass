@props(['rows' => []])
@if ($rows)
<dl {{ $attributes->class('pg-schedule') }}>
    @foreach ($rows as $row)
        <div>
            <dt>{{ $row['days'] }}</dt>
            @if ($row['hours'])
                <dd>{{ $row['hours'] }}</dd>
            @endif
        </div>
    @endforeach
</dl>
@endif
