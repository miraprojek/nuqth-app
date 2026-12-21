<?php

namespace App\Queries\Akademik;

use App\Enums\RumpunMapel;
use App\Enums\StatusKelasSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use App\Support\Akademik\Periode;
use Illuminate\Support\Facades\DB;

/**
 * Jadwal pondok + formal dalam satu linimasa (Tahap 12B, D-138). Diurutkan menurut hari dan jam nyata, bukan
 * nomor jam pelajaran, karena tiap unit punya jam sendiri. Rombel dari unit lain hanya ikut bila tahun ajarannya setara.
 *
 * @phpstan-type Baris array{id: int, hari: int, mulai: string, selesai: string, mapel: string, nama_arab: string|null, rumpun: RumpunMapel, kelas_id: int, rombel: string, tipe: TipeRombel, unit: string, pengajar: string|null, ruang: string|null}
 */
final class JadwalGabungan
{
    public const FILTER = ['gabungan' => 'Gabungan', 'pondok' => 'Khusus Pondok / TMI', 'formal' => 'Khusus Formal'];

    /** Filter dari URL: nilai asing dianggap "gabungan". */
    public static function filter(mixed $nilai): string
    {
        return is_string($nilai) && isset(self::FILTER[$nilai]) ? $nilai : 'gabungan';
    }

    /** @return array<int, list<Baris>> hari => slot berurutan */
    public function santri(Santri $santri, string $filter = 'gabungan'): array
    {
        return $this->susun(self::rombelSantri($santri), $filter);
    }

    /**
     * Jadwal rombel ini beserta rombel jalur lain yang diikuti pesertanya.
     *
     * @return array<int, list<Baris>>
     */
    public function kelas(Kelas $kelas, string $filter = 'gabungan'): array
    {
        $pasangan = DB::table('kelas_santri as a')->join('kelas_santri as b', 'b.santri_id', '=', 'a.santri_id')->join('kelas as k', 'k.id', '=', 'b.kelas_id')
            ->where('a.kelas_id', $kelas->id)->where('a.status', StatusKelasSantri::Aktif->value)->where('b.status', StatusKelasSantri::Aktif->value)
            ->whereNull('k.deleted_at')->whereIn('k.tahun_ajaran_id', Periode::setara($kelas->tahun_ajaran_id))
            ->distinct()->pluck('b.kelas_id')->map(fn (mixed $id): int => (int) $id)->all();

        return $this->susun(array_values(array_unique([$kelas->id, ...$pasangan])), $filter);
    }

    /**
     * Rombel aktif santri pada periode rombel utamanya.
     *
     * @return list<int>
     */
    public static function rombelSantri(Santri $santri): array
    {
        $ids = AnggotaRombel::kelasIds($santri);

        if (count($ids) < 2) {
            return $ids;
        }

        $ta = (int) DB::table('kelas')->where('id', $ids[0])->value('tahun_ajaran_id');
        $setara = DB::table('kelas')->whereIn('id', $ids)->whereIn('tahun_ajaran_id', Periode::setara($ta))->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        return array_values(array_intersect($ids, $setara));
    }

    /**
     * @param  list<int>  $kelasIds
     * @return array<int, list<Baris>>
     */
    private function susun(array $kelasIds, string $filter): array
    {
        $tipe = ['pondok' => TipeRombel::PondokTmi, 'formal' => TipeRombel::Formal][$filter] ?? null;

        $baris = DB::table('jadwal as j')->join('jam_pelajaran as jp', 'jp.id', '=', 'j.jam_pelajaran_id')
            ->join('mapel_kelas as mk', 'mk.id', '=', 'j.mapel_kelas_id')->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
            ->join('kelas as k', 'k.id', '=', 'j.kelas_id')->join('units as un', 'un.id', '=', 'k.unit_id')
            ->leftJoin('pegawai as p', 'p.id', '=', 'mk.pegawai_id')->leftJoin('users as u', 'u.id', '=', 'p.user_id')->leftJoin('ruang as r', 'r.id', '=', 'j.ruang_id')
            ->whereIn('j.kelas_id', $kelasIds)->whereNull('k.deleted_at')
            ->when($tipe !== null, fn ($q) => $q->where('k.tipe_rombel', $tipe->value))
            ->orderBy('j.hari')->orderBy('jp.mulai')->orderBy('k.nama')
            ->get(['j.id', 'j.hari', 'jp.mulai', 'jp.selesai', 'm.nama as mapel', 'm.nama_arab', 'm.rumpun', 'k.id as kelas_id', 'k.nama as rombel', 'k.tipe_rombel', 'un.kode as unit', 'u.name as pengajar', 'r.kode as ruang']);

        $hasil = [];

        foreach ($baris as $b) {
            $hasil[(int) $b->hari][] = [
                'id' => (int) $b->id,
                'hari' => (int) $b->hari,
                'mulai' => substr((string) $b->mulai, 0, 5),
                'selesai' => substr((string) $b->selesai, 0, 5),
                'mapel' => (string) $b->mapel,
                'nama_arab' => $b->nama_arab,
                'rumpun' => RumpunMapel::from((string) $b->rumpun),
                'kelas_id' => (int) $b->kelas_id,
                'rombel' => (string) $b->rombel,
                'tipe' => TipeRombel::from((string) $b->tipe_rombel),
                'unit' => (string) $b->unit,
                'pengajar' => $b->pengajar,
                'ruang' => $b->ruang,
            ];
        }

        return $hasil;
    }
}
