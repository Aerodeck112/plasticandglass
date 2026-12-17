<x-filament-widgets::widget>
    <x-filament::section heading="Activitatea angajaților" :description="$periodLabel">
        @include('filament.crm.partials.styles')
        @if ($rows === [])
            <p class="crm-muted">Nicio activitate înregistrată în perioada selectată.</p>
        @else
            <div class="crm-scroll">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Angajat</th>
                            <th class="crm-num">Mutări în pipeline</th>
                            <th class="crm-num">Comunicări</th>
                            <th class="crm-num">Oferte trimise</th>
                            <th class="crm-num">Sarcini finalizate</th>
                            <th class="crm-num">Solicitări deschise alocate</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ $row['user'] }}</td>
                                <td class="crm-num">{{ $row['stage_moves'] }}</td>
                                <td class="crm-num">{{ $row['communications'] }}</td>
                                <td class="crm-num">{{ $row['quotes_sent'] }}</td>
                                <td class="crm-num">{{ $row['tasks_done'] }}</td>
                                <td class="crm-num">{{ $row['open_leads'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
