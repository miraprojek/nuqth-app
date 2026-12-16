<?php

namespace App\Support\Portal;

/**
 * Isi kapsul navigasi bawah & Akses Cepat Portal (SPEC §11, §15A.5 B; D-116/D-118).
 * Wali: Beranda · Kehadiran · Hafalan & Nilai · Tagihan · Pesan.
 * Santri: Beranda · Jadwal · AI Tutor (tengah, Kuningan bertinta --on-gold) · Hafalan · Profil.
 */
final class MenuPortal
{
    /** @return list<array{label: string, url: string, ikon: string, aktif: bool, sorot?: bool}> */
    public static function nav(KonteksPortal $k, string $aktif): array
    {
        $item = $k->isWali()
            ? [
                ['portal', 'Beranda', 'beranda'],
                ['portal.kehadiran', 'Kehadiran', 'absen'],
                ['portal.hafalan', 'Hafalan & Nilai', 'tahfidz'],
                ['portal.tagihan', 'Tagihan', 'tagihan'],
                ['portal.pesan', 'Pesan', 'pesan'],
            ]
            : [
                ['portal', 'Beranda', 'beranda'],
                ['portal.jadwal', 'Jadwal', 'jadwal'],
                ['portal.tutor', 'AI Tutor', 'ai'],
                ['portal.hafalan', 'Hafalan', 'tahfidz'],
                ['portal.profil', 'Profil', 'profil'],
            ];

        return array_map(fn (array $i): array => [
            'label' => $i[1], 'url' => route($i[0]), 'ikon' => $i[2],
            'aktif' => $aktif === $i[0] || ($i[0] === 'portal.hafalan' && $aktif === 'portal.nilai'),
            'sorot' => $i[0] === 'portal.tutor',
        ], $item);
    }

    /** @return list<array{label: string, url: string, ikon: string}> */
    public static function aksesCepat(KonteksPortal $k): array
    {
        return $k->isWali()
            ? [
                ['label' => 'Izin pulang', 'url' => route('portal.kehadiran').'#ajukan-izin', 'ikon' => 'izin'],
                ['label' => 'Konfirmasi transfer', 'url' => route('portal.tagihan').'#konfirmasi', 'ikon' => 'transfer'],
                ['label' => 'Nilai & rapor', 'url' => route('portal.nilai'), 'ikon' => 'rapor'],
                ['label' => 'Bantuan', 'url' => route('portal.pesan').'#tiket', 'ikon' => 'bantuan'],
            ]
            : [
                ['label' => 'Tugas', 'url' => route('portal.jadwal').'#tugas', 'ikon' => 'jurnal'],
                ['label' => 'Nilai & rapor', 'url' => route('portal.nilai'), 'ikon' => 'rapor'],
                ['label' => 'Kehadiran', 'url' => route('portal.kehadiran'), 'ikon' => 'absen'],
                ['label' => 'Pengumuman', 'url' => route('portal.pesan'), 'ikon' => 'pengumuman'],
            ];
    }
}
