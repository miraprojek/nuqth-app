<?php

/*
| Backup terenkripsi (Tahap 13B, D-243). Perintah: `cadangan:buat` dan `cadangan:pulihkan`. Panduan: docs/RESTORE.md.
| Kunci enkripsi diturunkan dari APP_KEY: tanpa APP_KEY, arsip tidak bisa dibuka siapa pun.
*/

return [

    // Tempat arsip `.nqc`. Butuh ruang kosong sekitar tiga kali ukuran arsip: dump, zip, dan arsip jadi.
    'folder' => env('CADANGAN_FOLDER') ?: storage_path('app/cadangan'),

    // Folder di disk lain (mis. mount rclone atau NAS). Kosong = tidak disalin.
    'folder_luar' => env('CADANGAN_FOLDER_LUAR'),

    // Folder berisi `mysqldump` dan `mysql`. Kosong = memakai PATH.
    'folder_biner' => env('CADANGAN_FOLDER_BINER'),

    // Jumlah arsip yang disimpan per jenis.
    'retensi' => [
        'harian' => (int) env('CADANGAN_RETENSI_HARIAN', 7),
        'mingguan' => (int) env('CADANGAN_RETENSI_MINGGUAN', 5),
    ],

    // Nama di arsip => folder sumber.
    'sumber' => [
        'privat' => storage_path('app/private'),
        'publik' => storage_path('app/public'),
    ],

    // Folder tingkat pertama yang dilewati. Folder backup sendiri selalu dilewati, supaya arsip tidak memuat arsip.
    'kecuali' => ['tmp', 'livewire-tmp', 'cadangan-dev', 'cadangan'],

];
