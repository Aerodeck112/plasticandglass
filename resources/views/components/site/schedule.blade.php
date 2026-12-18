@props(['rows' => [], 'note' => true])
@php $scheduleNote = $note ? $site->company('schedule_note') : null; @endphp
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
{{-- Free-text remark from Sistem → Setări → Companie („Observații program”), shown wherever the schedule is. --}}
@if ($rows && is_string($scheduleNote))
    <p class="pg-schedule__note">{{ $scheduleNote }}</p>
@endif
