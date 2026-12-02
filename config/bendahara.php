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

    // Tanggal Hijriah mengikuti acuan ini (Kemenag bisa berbeda ±1 hari dari kalender lain).
    // Perbarui bila tanggal Hijriah di surat meleset; bisa juga diedit langsung di form surat.
    'hijriah' => [
        'acuan' => ['masehi' => env('HIJRIAH_ACUAN_MASEHI', '2026-11-12'), 'hijriah' => [1, 6, 1448]], // 1 Jumadil Akhir 1448 H
    ],

    'surat' => [
        // Sumber dana yang tidak lewat Surat Permohonan Pencairan Dana.
        'sumber_dikecualikan' => ['Uang Pangkal'],
        'kepada' => ['Ibu Deny Kurnia Nawangsari', 'Bendahara Yayasan IDN', 'di Tempat'],
        'penandatangan' => [
            'bendahara' => ['judul' => 'Diajukan Oleh,', 'nama' => 'Deni Aditya W', 'jabatan' => 'Bendahara Unit'],
            'kepala_unit' => ['judul' => 'Mengetahui / Menyetujui,', 'nama' => 'Salim Hartono, S.Kom', 'jabatan' => 'Kepala Unit/Bidang'],
        ],
        // Berapa baris terakhir sheet Nomor Pengajuan yang ditampilkan untuk dipilih.
        'baris_ditampilkan' => 80,
    ],

    'uang_saku' => [
        'bank' => 'BSI',
        'rekening_nama' => 'Deni Aditya Warman',
        'rekening_nomor' => '7202954884',
        'sumber_dana' => 'Titipan',
    ],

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

    // Rutinitas bendahara, tampil sebagai "Agenda hari ini" di Beranda.
    // `rute` (opsional) = halaman aplikasi yang dibuka dari agenda itu.
    'rutin' => [
        'harian' => ['Open chats', 'Cek SPP masuk dan share kwitansinya', 'Rekap nota-nota', 'Kunci kamar', 'Isi jurnal'],
        // 1 = Senin … 5 = Jumat
        'pekanan' => [
            1 => [
                ['teks' => 'Reminder piket kamar guru dan ceklisnya'],
                ['teks' => 'Share pendataan porsi ke grup teacher'],
                ['teks' => 'Proses pengajuan-pengajuan masuk', 'rute' => ['pengajuan.index', ['status' => 'perlu']]],
                ['teks' => 'LPJ: rekap, tagih dan review', 'rute' => ['pengajuan.index', ['status' => 'lpj']]],
                ['teks' => 'Tarik uang saku dari rekening yayasan', 'rute' => ['uang-saku.create', []]],
            ],
            2 => [
                ['teks' => 'Rekap pengeluaran ekskul, dokumentasi dan LPJ-nya'],
                ['teks' => 'Tagih dan kasih uang ekskul berenang'],
                ['teks' => 'Bagi uang saku'],
            ],
            3 => [
                ['teks' => 'Meeting Rabu'],
                ['teks' => 'Input data porsi masuk'],
            ],
            4 => [
                ['teks' => 'Proses pengajuan-pengajuan masuk', 'rute' => ['pengajuan.index', ['status' => 'perlu']]],
                ['teks' => 'LPJ: rekap, tagih dan review', 'rute' => ['pengajuan.index', ['status' => 'lpj']]],
                ['teks' => 'Tarik uang saku dari rekening yayasan', 'rute' => ['uang-saku.create', []]],
            ],
            5 => [
                ['teks' => 'Meeting Jumat'],
                ['teks' => 'Print menu makan dan tempel di dapur'],
                ['teks' => 'Tagih dan kasih uang ekskul-ekskul'],
                ['teks' => 'Rekap pengeluaran ekskul, dokumentasi dan LPJ-nya'],
                ['teks' => 'Bagi uang saku'],
            ],
        ],
        // Tanggal yang melebihi jumlah hari bulan itu jatuh di hari terakhir bulan.
        'bulanan' => [
            1 => [['teks' => 'Dropping pagu']],
            10 => [['teks' => 'Share reminder SPP']],
            20 => [['teks' => 'Reminder SPP, rekap dan tagih one by one'], ['teks' => 'Tagih monthly report IDN Hebat']],
            25 => [['teks' => 'Prepare file RKA, share ke main manajemen', 'rute' => ['lembar.rka', []]]],
            28 => [['teks' => 'Reminder & check RKA', 'rute' => ['lembar.rka', []]]],
            29 => [['teks' => 'Finishing RKA', 'rute' => ['lembar.rka', []]]],
            30 => [['teks' => 'Reminder SPP']],
        ],
    ],

    // Form Tunjangan Yayasan (bukan FPA): hanya ditempel tanda tangan Kepala Unit di kolom "Disetujui oleh".
    'tunjangan' => [
        'nama_kepala_unit' => 'Salim Hartono, S.Kom', // pengganti titik-titik di bawah tanda tangan
        'sumber_dana' => 'SPP',
        'jenis' => ['Kesehatan Rawat Jalan', 'Kesehatan Rawat Inap', 'Pernikahan', 'Kelahiran', 'Kematian'],
        // Nama kegiatan RKA yang dicari untuk saran kode, per jenis.
        'rka' => [
            'Kesehatan Rawat Jalan' => 'Tunjangan Kesehatan Rawat Jalan',
            'Kesehatan Rawat Inap' => 'Tunjangan Kesehatan Rawat Inap',
            'default' => 'Tunjangan Lainnya',
        ],
    ],

    // Pengajuan reimburse dari kuitansi / nota / LPJ.
    'reimburse' => [
        'permintaan_dari' => 'SMP SMK',
    ],
];
