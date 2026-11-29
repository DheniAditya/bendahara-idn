<?php

return [
    'unit' => 'IDN Boarding School Solo',
    'kota' => 'Karanganyar',

    'sheets' => [
        'nomor_pengajuan' => [
            'id' => env('SHEET_NOMOR_PENGAJUAN_ID', '1Ffvve3o-LllXF5qiz95DlcDYiuLU9iNbIv3HBAEMGOQ'),
            'tab' => env('SHEET_NOMOR_PENGAJUAN_TAB', '26-27'),
            'prefix_default' => 'FPA/SLO/2026/',
        ],
        'rka' => [
            'id' => env('SHEET_RKA_ID', '14694OWb_3CaWsUIrObXRzN4VgsHkPHw7LOyT57C5ZFQ'),
        ],
    ],

    'drive' => [
        'folder_tanda_tangan' => env('DRIVE_FOLDER_TTD', '1DqcOPOYV51AfM4CvwyT8OBKqrsUzt-r4'),
        'folder_form_publik' => env('DRIVE_FOLDER_FORM_PUBLIK', '1BdyDXeZ7A8YNVbF7_Iw4vsTeintdZayc'),
    ],

    'sumber_dana' => ['SPP', 'Daftar Ulang', 'Uang Pangkal', 'Titipan'],

    // Pengajuan di atas nilai ini otomatis memakai kolom tanda tangan Direktur Pendidikan.
    'batas_ttd_direktur' => 3000000,

    // Penanda tangan. `kata_kunci` dicocokkan (huruf kecil) dengan nama file di folder tanda tangan.
    'penandatangan' => [
        'bendahara' => [
            'judul' => 'Diajukan oleh,',
            'jabatan' => '(Bendahara)',
            'nama' => 'Deni Aditya W., S.Tr.Kom',
            'tempat' => 'Karanganyar',
            'kata_kunci' => ['deni'],
        ],
        'kepala_unit' => [
            'judul' => 'Diverifikasi oleh,',
            'jabatan' => '(Kepala Unit)',
            'nama' => 'Salim Hartono, M.Kom., Gr',
            'tempat' => 'Karanganyar',
            'kata_kunci' => ['salim'],
        ],
        'direktur' => [
            'judul' => 'Disetujui oleh,',
            'jabatan' => '(Direktur Pendidikan)',
            'nama' => 'Syawal Tanjung, M.H',
            'tempat' => 'Jonggol',
            'kata_kunci' => ['syawal', 'tanjung'],
        ],
        'kabid_sdm' => [
            'judul' => 'Diverifikasi oleh,',
            'jabatan' => '(Kepala Bidang SDM)',
            'nama' => 'Boby Wahyu Saputra, M.Kom',
            'tempat' => 'Jonggol',
            'kata_kunci' => ['boby'],
        ],
    ],
];
