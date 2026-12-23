<?php

namespace App\Support\Potensi;

use App\Enums\MetodeGrouping;
use App\Models\PotensiDimensi;
use App\Models\PotensiHasil;
use App\Models\PotensiSesi;
use Illuminate\Validation\ValidationException;

/**
 * Data hasil KM satu rombel ↔ `AutoGrouping`. Susunan suntingan diperiksa di sini supaya tidak ada anggota ganda, hilang, atau asing.
 *
 * @phpstan-import-type Siswa from AutoGrouping
 * @phpstan-import-type Kelompok from AutoGrouping
 */
final class PembagiKelompok
{
    /** @return list<Siswa> */
    public static function siswa(PotensiSesi $sesi, int $kelasId): array
    {
        return array_values(PotensiHasil::query()->withoutGlobalScope('unit')->with('santri')->diri()->where('sesi_id', $sesi->id)->rombel([$kelasId])->orderBy('santri_id')->get()
            ->map(fn (PotensiHasil $h): array => ['id' => $h->santri_id, 'jk' => $h->santri->jk->value, 'persen' => $h->persen, 'urutan' => $h->urutan])->all());
    }

    /**
     * @param  list<Siswa>  $siswa
     * @return array<string, mixed>
     */
    public static function bagi(PotensiSesi $sesi, array $siswa, MetodeGrouping $metode, ?int $jumlah, ?int $kapasitas, int $seed): array
    {
        $dimensi = self::dimensi($sesi);

        return $metode === MetodeGrouping::Heterogen
            ? AutoGrouping::heterogen($siswa, array_keys($dimensi), $jumlah ?? 1, $seed)
            : AutoGrouping::homogen($siswa, $dimensi, $jumlah, $kapasitas);
    }

    /**
     * @param  list<Siswa>  $siswa
     * @param  list<array{nama: string, kode?: string|null, anggota: list<int>}>  $kelompok
     * @return array<string, mixed>
     */
    public static function periksaSuntingan(PotensiSesi $sesi, array $siswa, MetodeGrouping $metode, array $kelompok): array
    {
        $peta = array_column($siswa, null, 'id');
        $kelompok = array_map(fn (array $k): array => ['nama' => $k['nama'], 'kode' => $k['kode'] ?? null, 'anggota' => array_map(intval(...), $k['anggota'])], $kelompok);
        $anggota = array_merge(...array_column($kelompok, 'anggota'));

        if (count($anggota) !== count(array_unique($anggota)) || array_diff($anggota, array_keys($peta)) !== []) {
            throw ValidationException::withMessages(['kelompok' => 'Ada anggota ganda atau bukan peserta kelas ini.']);
        }

        $sisa = array_values(array_diff(array_keys($peta), $anggota));

        if ($metode === MetodeGrouping::Heterogen) {
            if ($sisa !== []) {
                throw ValidationException::withMessages(['kelompok' => count($sisa).' '.istilah('santri').' belum masuk kelompok.']);
            }

            return ['kelompok' => $kelompok, 'skor_keseimbangan' => AutoGrouping::skorKeseimbangan(array_column($kelompok, 'anggota'), $peta, array_keys(self::dimensi($sesi)))];
        }

        $teratas = 0;

        foreach ($kelompok as $k) {
            $teratas += count(array_filter($k['anggota'], fn (int $id): bool => ($peta[$id]['urutan'][0] ?? null) === $k['kode']));
        }

        return ['kelompok' => $kelompok, 'tanpa_kelompok' => $sisa, 'persen_teratas' => (int) round($teratas / count($peta) * 100)];
    }

    /** @return array<string, string> */
    public static function dimensi(PotensiSesi $sesi): array
    {
        return $sesi->instrumen->dimensiPakai()->mapWithKeys(fn (PotensiDimensi $d): array => [$d->kode => $d->nama])->all();
    }
}
