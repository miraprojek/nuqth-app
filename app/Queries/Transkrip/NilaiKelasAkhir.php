<?php

namespace App\Queries\Transkrip;

use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\KomponenUjianPraktik;
use App\Models\Mapel;
use App\Models\NilaiUjianPraktik;
use App\Models\NilaiUjianSekolah;
use App\Support\Akademik\HitungNilai;
use App\Support\Format\AngkaId;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;

/** Nilai Ujian Niha'i dan Ujian Praktik kelas akhir Pondok (D-186, D-187), dasar transkrip dan clearance. Hanya membaca data. */
final class NilaiKelasAkhir
{
    /** Kelas 6 Biasa dan 6 Int. */
    public const TINGKAT = 6;

    /** Rombel yang boleh diisi nilai ujian akhir: semua rombel formal, atau rombel pondok kelas akhir. */
    public static function rombel(Builder $q): void
    {
        $q->where(fn (Builder $w) => $w->where('tipe_rombel', TipeRombel::Formal->value)->orWhere(self::rombelPondok(...)));
    }

    public static function rombelPondok(Builder $q): void
    {
        $q->where('tipe_rombel', TipeRombel::PondokTmi->value)->where('tingkat', self::TINGKAT);
    }

    /** @return array<int, float> mapel_id → nilai */
    public function nihai(int $santriId, int $unitId, int $tahunAjaranId): array
    {
        return NilaiUjianSekolah::query()->withoutGlobalScopes(['unit'])->where('santri_id', $santriId)->where('unit_id', $unitId)
            ->where('jalur', TipeRombel::PondokTmi->value)->where('tahun_ajaran_id', $tahunAjaranId)->whereNotNull('nilai')
            ->pluck('nilai', 'mapel_id')->map(fn (mixed $n): float => (float) $n)->all();
    }

    /**
     * Komponen aktif beserta nilainya; kosong bila santri belum punya satu pun nilai praktik.
     *
     * @return list<array{kode: string, nama_id: string, nama_ar: string|null, nama_en: string|null, kkm: int, nilai: float|null, masuk_kumulatif: bool}>
     */
    public function praktik(int $santriId, int $unitId, int $tahunAjaranId): array
    {
        $komponen = self::komponen($unitId);
        $nilai = $this->nilaiPraktik($santriId, $tahunAjaranId, $komponen);

        return $nilai === [] ? [] : array_values($komponen->map(fn (KomponenUjianPraktik $k): array => [
            'kode' => $k->kode, 'nama_id' => $k->nama_id, 'nama_ar' => $k->nama_ar, 'nama_en' => $k->nama_en, 'kkm' => $k->kkm,
            'nilai' => $nilai[$k->id] ?? null, 'masuk_kumulatif' => $k->masuk_kumulatif,
        ])->all());
    }

    /** @return Collection<int, KomponenUjianPraktik> komponen aktif, urut tampil */
    public static function komponen(int $unitId): Collection
    {
        return KomponenUjianPraktik::query()->withoutGlobalScopes(['unit'])->where('unit_id', $unitId)->where('aktif', true)->orderBy('urutan')->orderBy('id')->get();
    }

    /**
     * Mapel yang diujikan di rombel ini wajib bernilai dan mencapai KKM.
     *
     * @return list<string>
     */
    public function nihaiBelumTuntas(int $santriId, Kelas $kelas): array
    {
        $diujikan = NilaiUjianSekolah::query()->withoutGlobalScopes(['unit'])->where('unit_id', $kelas->unit_id)->where('jalur', TipeRombel::PondokTmi->value)
            ->where('tahun_ajaran_id', $kelas->tahun_ajaran_id)->whereNotNull('nilai')
            ->whereIn('santri_id', KelasSantri::query()->where('kelas_id', $kelas->id)->select('santri_id'))->distinct()->pluck('mapel_id');

        if ($diujikan->isEmpty()) {
            return ["Nilai Ujian Niha'i belum diisi."];
        }

        $nilai = $this->nihai($santriId, $kelas->unit_id, $kelas->tahun_ajaran_id);

        return self::belumTuntas("Niha'i", Mapel::query()->withoutGlobalScopes()->whereIn('id', $diujikan)->orderBy('nama')->get()
            ->map(fn (Mapel $m): array => [$m->nama, $nilai[$m->id] ?? null, $m->kkm])->all());
    }

    /** @return list<string> komponen aktif `wajib_lulus` yang belum bernilai atau di bawah KKM */
    public function praktikBelumTuntas(int $santriId, Kelas $kelas): array
    {
        $wajib = self::komponen($kelas->unit_id)->where('wajib_lulus', true);
        $nilai = $this->nilaiPraktik($santriId, $kelas->tahun_ajaran_id, $wajib);

        return self::belumTuntas('Praktik', $wajib->map(fn (KomponenUjianPraktik $k): array => [$k->nama_id, $nilai[$k->id] ?? null, $k->kkm])->all());
    }

    /**
     * @param  Collection<int, KomponenUjianPraktik>  $komponen
     * @return array<int, float> komponen_id → nilai
     */
    private function nilaiPraktik(int $santriId, int $tahunAjaranId, Collection $komponen): array
    {
        return NilaiUjianPraktik::query()->withoutGlobalScopes(['unit'])->where('santri_id', $santriId)->where('tahun_ajaran_id', $tahunAjaranId)
            ->whereIn('komponen_id', $komponen->pluck('id'))->whereNotNull('nilai')->pluck('nilai', 'komponen_id')->map(fn (mixed $n): float => (float) $n)->all();
    }

    /**
     * @param  array<int, array{0: string, 1: float|null, 2: int}>  $baris  nama, nilai, KKM
     * @return list<string>
     */
    private static function belumTuntas(string $ujian, array $baris): array
    {
        $hasil = [];

        foreach ($baris as [$nama, $nilai, $kkm]) {
            if (HitungNilai::tuntas($nilai, $kkm) !== true) {
                $hasil[] = "{$ujian} {$nama}: ".($nilai === null ? 'belum ada nilai.' : AngkaId::nilai($nilai)." di bawah KKM {$kkm}.");
            }
        }

        return $hasil;
    }
}
