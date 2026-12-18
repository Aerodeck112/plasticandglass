<?php

// Romanian strings missing from Filament's bundled `ro` translation (merged over the vendor file by Laravel).
// Regenerate the list of gaps after a Filament upgrade: compare vendor/filament/*/resources/lang/en with …/ro.
return [
    'empty' => [
        'heading' => 'Nu există :model',
    ],
    'column_manager' => [
        'position' => 'Poziția :position din :count.',
        'position_in_group' => 'Poziția :position din :count în :group.',
        'reordered' => ':column a fost mutată pe poziția :position din :count.',
        'reordered_deferred' => ':column a fost mutată pe poziția :position din :count. Aplicați coloanele pentru a salva modificările.',
        'reordered_in_group' => ':column a fost mutată pe poziția :position din :count în :group.',
        'reordered_in_group_deferred' => ':column a fost mutată pe poziția :position din :count în :group. Aplicați coloanele pentru a salva modificările.',
        'actions' => [
            'move_up' => [
                'label' => 'Mută :column în sus',
            ],
            'move_down' => [
                'label' => 'Mută :column în jos',
            ],
            'reorder' => [
                'label' => 'Reordonează coloana',
            ],
        ],
    ],
    'columns' => [
        'editable' => [
            'saving' => 'Se salvează modificarea...',
            'saved' => 'Modificarea a fost salvată.',
            'failure' => 'Salvarea nu a putut fi confirmată. Reîncărcați pagina înainte de a încerca din nou.',
            'unavailable' => 'Acest element nu mai poate fi editat.',
        ],
        'icon' => [
            'boolean' => [
                'true' => 'Da',
                'false' => 'Nu',
            ],
        ],
    ],
    'actions' => [
        'reorder_record' => [
            'label' => 'Reordonează elementul :key',
        ],
        'move_record_up' => [
            'label' => 'Mută :label în sus',
        ],
        'move_record_down' => [
            'label' => 'Mută :label în jos',
        ],
        'toggle_record_content' => [
            'label' => 'Extinde/restrânge elementul :key',
        ],
    ],
    'loading' => 'Se încarcă...',
    'reordering' => [
        'position' => ':label, poziția :position din :count.',
        'moved' => ':label a fost mutat pe poziția :position din :count.',
    ],
    'result_count' => '{0} Niciun rezultat|{1} :count rezultat|[2,*] :count rezultate',
];
