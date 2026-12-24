<?php

namespace App\Support\Surat;

use App\Enums\JenisSurat;
use App\Models\SuratProfil;
use App\Models\Unit;
use App\Models\Yayasan;
use App\Support\Dokumen\KopLembaga;
use App\Support\Dokumen\NomorPegawai;

/**
 * Satu sumber kop, kode, pola nomor, dan penandatangan surat resmi per penerbit (D-224). Rapor tetap memakai `KopLembaga`.
 *
 * @phpstan-type Profil array{kunci: string, unit_id: int|null, kode: string, yayasan: string, lembaga: string, subjudul: string, identitas_izin: string, alamat: string, telepon: string, surel: string, laman: string, kota: string,
 *     logo: string|null, logo_yayasan: string|null, pola: string, kode_jenis: array<string, string>, penandatangan: array{pegawai_id: int|null, nama: string, jabatan: string, nomor: string}}
 */
final class ProfilSurat
{
    public const KODE_PONDOK = 'PPTDA';

    public const POLA = '{urut:3}/{kode_jenis}/{kode_lembaga}/{bulan_romawi}/{tahun}';

    public static function kunci(?int $unitId): string
    {
        return $unitId === null ? 'pondok' : 'unit-'.$unitId;
    }

    /** "Pimpinan Pondok" + "Pondok Pesantren X" → "Pimpinan Pondok Pesantren X", tanpa kata yang dobel. */
    public static function sebutan(string $jabatan, string $lembaga): string
    {
        return (string) preg_replace('/(?<!\pL)(\pL+) \1(?!\pL)/iu', '$1', trim($jabatan.' '.$lembaga), 1);
    }

    /** Kode yang berlaku bila profil belum disimpan. */
    public static function kodeBawaan(?Unit $unit): string
    {
        return $unit === null ? self::KODE_PONDOK : trim((string) preg_replace('/[^A-Z0-9.\-]+/', '-', strtoupper($unit->kode)), '-');
    }

    /** @return Profil */
    public static function untuk(?int $unitId): array
    {
        $unit = $unitId === null ? null : Unit::query()->withoutGlobalScopes()->findOrFail($unitId);
        $p = SuratProfil::query()->withoutGlobalScope('unit')->with('penandatangan.user')->where('kunci', self::kunci($unitId))->first();
        $kop = $unit === null ? null : KopLembaga::untuk($unit);
        $yayasan = Yayasan::query()->first();
        $nama = $p?->penandatangan?->nama() ?? $p->penandatangan_nama ?? $kop['kepala'] ?? '';
        $logoPondok = LogoSurat::simpan('public', pengaturan('pondok.logo'));

        return [
            'kunci' => self::kunci($unitId), 'unit_id' => $unitId, 'kode' => $p->kode_surat_lembaga ?? self::kodeBawaan($unit),
            'yayasan' => (string) ($p === null ? $yayasan?->nama : $p->yayasan),
            'lembaga' => $p->lembaga ?? $unit->nama ?? (string) pengaturan('pondok.nama', 'Pondok Pesantren'),
            'subjudul' => (string) $p?->subjudul,
            'identitas_izin' => (string) ($p === null ? ($unit?->npsn ? 'NPSN '.$unit->npsn : '') : $p->identitas_izin),
            'alamat' => (string) ($p === null ? ($kop['alamat'] ?? pengaturan('pondok.alamat')) : $p->alamat),
            'telepon' => (string) ($p === null ? ($unit->identitas['telepon'] ?? pengaturan('pondok.telepon')) : $p->telepon),
            'surel' => (string) ($p === null ? ($unit->identitas['email'] ?? pengaturan('pondok.email')) : $p->surel),
            'laman' => (string) ($p === null ? ($unit->identitas['website'] ?? '') : $p->laman),
            'kota' => (string) ($p->kota ?? $kop['kota'] ?? pengaturan('pondok.kota_ttd')),
            'logo' => $p->logo ?? $logoPondok,
            'logo_yayasan' => $p?->pakai_logo_yayasan ? (LogoSurat::simpan('public', $yayasan?->logo) ?? $logoPondok) : null,
            'pola' => $p->pola_nomor ?? self::POLA,
            'kode_jenis' => [...array_combine(array_column(JenisSurat::resmi(), 'value'), array_map(fn (JenisSurat $j): string => $j->kodeBawaan(), JenisSurat::resmi())), ...($p->kode_jenis ?? [])],
            'penandatangan' => [
                'pegawai_id' => $p?->penandatangan_pegawai_id, 'nama' => $nama,
                'jabatan' => (string) ($p->penandatangan_jabatan ?? $kop['jabatan'] ?? istilah('mudir')),
                'nomor' => NomorPegawai::label($p->penandatangan->niy ?? $p->penandatangan_nomor ?? ($p?->penandatangan_nama === null ? ($kop['nomor'] ?? null) : null)),
            ],
        ];
    }

    /**
     * Bagian profil yang dibekukan di surat.
     *
     * @param  Profil  $p
     * @return array<string, string|null>
     */
    public static function kop(array $p): array
    {
        return ['kode' => $p['kode'], 'yayasan' => $p['yayasan'], 'lembaga' => $p['lembaga'], 'subjudul' => $p['subjudul'], 'identitas_izin' => $p['identitas_izin'], 'alamat' => $p['alamat'],
            'kontak' => KopLembaga::kontak($p['telepon'], $p['surel'], $p['laman']), 'kota' => $p['kota'], 'logo' => $p['logo'], 'logo_yayasan' => $p['logo_yayasan']];
    }
}
