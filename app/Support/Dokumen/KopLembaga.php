<?php

namespace App\Support\Dokumen;

use App\Models\Pegawai;
use App\Models\PengaturanRapor;
use App\Models\Unit;
use App\Models\Yayasan;
use App\Support\Telepon;

/** Data kop & pejabat penanda tangan dokumen rapor/analitik per unit (D-172). Hanya membaca data. */
final class KopLembaga
{
    /** @return array{unit: string, yayasan: string, npsn: string|null, alamat: string, kontak: string, kota: string, jabatan: string, kepala: string|null, nomor: string|null} */
    public static function untuk(Unit $unit): array
    {
        $i = $unit->identitas ?? [];
        $pejabat = $unit->kepala_user_id === null ? null : Pegawai::query()->withoutGlobalScopes()->where('user_id', $unit->kepala_user_id)->first();

        return [
            'unit' => $unit->nama,
            'yayasan' => (string) (Yayasan::query()->value('nama') ?: pengaturan('pondok.nama', 'Pondok Pesantren')),
            'npsn' => $unit->npsn,
            'alamat' => self::alamat($unit->alamat ?: (string) pengaturan('pondok.alamat', ''), $i),
            'kontak' => self::kontak($i['telepon'] ?? pengaturan('pondok.telepon'), $i['email'] ?? pengaturan('pondok.email'), $i['website'] ?? null),
            'kota' => (string) ($i['kabupaten'] ?? pengaturan('pondok.kota_ttd', '')),
            'jabatan' => PengaturanRapor::untukUnit($unit->id)->jabatan_kepala ?: 'Kepala',
            'kepala' => $unit->kepala?->name,
            'nomor' => $pejabat?->niy,
        ];
    }

    /**
     * Alamat utama dilengkapi desa/kecamatan/kabupaten/provinsi/kode pos dari units.identitas, tanpa mengulang yang sudah tertulis.
     *
     * @param  array<string, mixed>  $identitas
     */
    public static function alamat(?string $utama, array $identitas): string
    {
        $hasil = trim((string) $utama);

        foreach (['desa' => 'Desa ', 'kecamatan' => 'Kec. ', 'kabupaten' => 'Kab. ', 'provinsi' => '', 'kode_pos' => ''] as $kunci => $awalan) {
            $nilai = trim((string) ($identitas[$kunci] ?? ''));

            $sudah = ['desa' => '/\b(desa|kel)/i', 'kecamatan' => '/\bkec/i', 'kabupaten' => '/\b(kab|kota)\b/i'][$kunci] ?? null;

            if ($nilai === '' || mb_stripos($hasil, $nilai) !== false || ($sudah !== null && preg_match($sudah, (string) $utama) === 1)) {
                continue;
            }

            $berawalan = preg_match('/^(desa|kel|kec|kab|kota)/i', $nilai) === 1;
            $hasil .= ($hasil === '' ? '' : ($kunci === 'kode_pos' ? ' ' : ', ')).($berawalan ? '' : $awalan).$nilai;
        }

        return $hasil;
    }

    public static function kontak(mixed $telepon, mixed $email, mixed $website = null): string
    {
        $telepon = Telepon::tampil(is_string($telepon) ? $telepon : null);

        return implode(' · ', array_filter([$telepon === null ? null : 'Telp. '.$telepon, $email ?: null, preg_replace('#^https?://#', '', (string) $website) ?: null]));
    }
}
