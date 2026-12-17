<?php

/*
| Webhook keluar (SPEC §12, D-123). Setiap kiriman: POST JSON {id, event, terjadi_pada, data} dengan header
| X-Nuqth-Event, X-Nuqth-Delivery (uuid), X-Nuqth-Signature: t=<unix>,v1=<hex HMAC-SHA256(rahasia, "<t>.<badan>")>.
| Data sengaja ringkas (id, nomor, nama tampilan) — tanpa NIK, nomor HP, atau isi sensitif; ambil rincian lewat REST API.
*/

return [
    'event' => [
        'tiket.created' => [
            'label' => 'Tiket bantuan baru',
            'contoh' => ['tiket_id' => 12, 'nomor' => 'TK-2026-00012', 'kategori' => 'keuangan', 'judul' => 'Tagihan ganda', 'prioritas' => 'normal', 'unit_id' => 1],
        ],
        'pengumuman.published' => [
            'label' => 'Pengumuman tayang',
            'contoh' => ['pengumuman_id' => 7, 'judul' => 'Libur semester', 'tayang_mulai' => '2026-12-20T07:00:00+07:00', 'unit_id' => null],
        ],
        'pembayaran.lunas' => [
            'label' => 'Tagihan lunas',
            'contoh' => ['tagihan_id' => 301, 'santri_id' => 88, 'jenis' => 'SPP', 'periode' => '2026-12', 'jumlah' => 500000, 'unit_id' => 1],
        ],
        'spmb.diterima' => [
            'label' => 'Pendaftar SPMB diterima',
            'contoh' => ['pendaftar_id' => 41, 'nomor' => 'SPMB-2027-00041', 'nama' => 'Ahmad Fauzan', 'gelombang_id' => 2, 'unit_id' => 1],
        ],
        'minat_bakat.selesai' => [
            'label' => 'Tes minat bakat (RIASEC) selesai',
            'contoh' => ['tes_id' => 5, 'santri_id' => 88, 'kode' => 'SIA'],
        ],
        'agent_action.pending' => [
            'label' => 'Tindakan AI/API menunggu persetujuan',
            'contoh' => ['aksi' => 'keuangan.terbitkan_tagihan_massal', 'judul' => 'Terbitkan tagihan massal', 'risiko' => 'R2', 'kanal' => 'mcp'],
        ],
    ],

    // Jeda coba ulang (menit) setelah percobaan ke-n gagal; panjang daftar + 1 = batas percobaan.
    'jeda_menit' => [1, 5, 30, 120, 360],

    // Langganan dinonaktifkan otomatis setelah sekian kiriman gagal permanen berturut-turut.
    'nonaktif_setelah_gagal' => 20,
];
