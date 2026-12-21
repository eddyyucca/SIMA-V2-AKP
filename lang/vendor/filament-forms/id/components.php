<?php

return [
    'select' => [
        'required_description' => 'Pilih satu opsi.',
        // belum ada di terjemahan bawaan paket, jadi kuncinya bocor ke tombol kosongkan pilihan
        'actions' => ['clear' => ['label' => 'Kosongkan pilihan']],
    ],
    'repeater' => ['reordering' => [
        'item' => 'Baris',
        'position' => ':label, posisi :position dari :count',
        'moved' => ':label dipindah ke posisi :position dari :count',
    ]],
];
