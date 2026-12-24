<?php

namespace App\Support\Surat;

use App\Models\Pegawai;
use App\Models\PenugasanPengurus;
use App\Models\Santri;
use App\Models\Wali;
use Illuminate\Support\Carbon;

/** Isi templat surat dengan data santri: {nama_santri} {nis} {nisn} {kelas} {ttl} {jk} {alamat} {nama_wali} {tanggal} {pondok}. */
final class IsiSurat
{
    public static function render(string $templat, ?Santri $santri, ?string $tanggal = null): string
    {
        $data = ['{tanggal}' => ($tanggal !== null ? Carbon::parse($tanggal) : now())->translatedFormat('j F Y'),
            '{pondok}' => (string) pengaturan('pondok.nama', 'Pondok Pesantren')];

        if ($santri !== null) {
            $data += self::santri($santri);
        }

        return strtr($templat, $data);
    }

    /** @return array<string, string> */
    public static function santri(Santri $santri): array
    {
        $santri->loadMissing(['kelas', 'wali']);
        /** @var Wali|null $wali */
        $wali = $santri->wali->sortByDesc(fn (Wali $w): int => (int) data_get($w, 'pivot.is_utama'))->first();

        return [
            '{nama_santri}' => $santri->nama, '{nis}' => $santri->nis, '{nisn}' => (string) $santri->nisn,
            '{kelas}' => (string) $santri->kelas?->nama, '{jk}' => $santri->jk->getLabel(),
            '{ttl}' => trim(($santri->tempat_lahir ?? '').', '.($santri->tanggal_lahir?->translatedFormat('j F Y') ?? ''), ', '),
            '{alamat}' => (string) $santri->alamat, '{nama_wali}' => (string) $wali?->nama,
        ];
    }

    /**
     * Penanda pegawai untuk surat resmi. NIK, rekening, dan alamat rumah sengaja tidak tersedia.
     *
     * @return array<string, string>
     */
    public static function pegawai(Pegawai $p): array
    {
        return [
            '{nama_pegawai}' => $p->nama(), '{niy}' => (string) $p->niy, '{jabatan}' => self::jabatan($p), '{unit}' => (string) $p->unit()->withoutGlobalScopes()->value('nama'),
            '{ttl_pegawai}' => trim(($p->tempat_lahir ?? '').', '.($p->tanggal_lahir?->translatedFormat('j F Y') ?? ''), ', '), '{tmt}' => (string) $p->tmt?->translatedFormat('j F Y'),
        ];
    }

    /** Jabatan utama di masa khidmat berjalan; tanpa penugasan = jenis pegawainya. */
    public static function jabatan(Pegawai $p): string
    {
        return PenugasanPengurus::query()->withoutGlobalScope('unit')->berlaku()->with('jabatan')->where('pegawai_id', $p->id)->orderByDesc('is_utama')->first()?->jabatan->jabatan ?? $p->jenis->getLabel();
    }
}
