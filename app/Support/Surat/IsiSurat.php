<?php

namespace App\Support\Surat;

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
            $santri->loadMissing(['kelas', 'wali']);
            /** @var Wali|null $wali */
            $wali = $santri->wali->sortByDesc(fn (Wali $w): int => (int) data_get($w, 'pivot.is_utama'))->first();
            $data += [
                '{nama_santri}' => $santri->nama, '{nis}' => $santri->nis, '{nisn}' => (string) $santri->nisn,
                '{kelas}' => (string) $santri->kelas?->nama, '{jk}' => $santri->jk->getLabel(),
                '{ttl}' => trim(($santri->tempat_lahir ?? '').', '.($santri->tanggal_lahir?->translatedFormat('j F Y') ?? ''), ', '),
                '{alamat}' => (string) $santri->alamat, '{nama_wali}' => (string) $wali?->nama,
            ];
        }

        return strtr($templat, $data);
    }
}
