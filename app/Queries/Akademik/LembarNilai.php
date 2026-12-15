<?php

namespace App\Queries\Akademik;

use App\Enums\Semester;
use App\Enums\StatusKelasSantri;
use App\Models\Kelas;
use App\Models\KomponenNilai;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Nilai;
use App\Models\Penilaian;
use App\Models\Remedial;
use App\Support\Akademik\HitungNilai;
use Illuminate\Support\Facades\DB;

/**
 * Lembar nilai satu mapel-kelas per semester: komponen berlaku + bobot, santri, angka, nilai akhir,
 * remedial, dan ketuntasan. Satu sumber untuk grid input, finalisasi, rapor, dan legger (SPEC §6.3).
 *
 * @phpstan-type Komponen array{id: int, kode: string, nama: string, nama_arab: string|null, bobot: int}
 * @phpstan-type Baris array{santri_id: int, nis: string, nama: string, nilai: array<int, float|null>, deskripsi: string|null, akhir: float|null, lengkap: bool, remedial: float|null, rapor: float|null, tuntas: bool|null}
 * @phpstan-type Lembar array{mapel_kelas: MapelKelas, kelas: Kelas, mapel: Mapel, semester: Semester, tahun_ajaran_id: int, komponen: list<Komponen>, kkm: int, penilaian: Penilaian|null, final: bool, baris: list<Baris>}
 */
final class LembarNilai
{
    /** @return Lembar */
    public function untuk(MapelKelas $mk, Semester $semester): array
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($mk->kelas_id);
        $mapel = Mapel::query()->withoutGlobalScopes()->withTrashed()->findOrFail($mk->mapel_id);
        $penilaian = Penilaian::query()->where('mapel_kelas_id', $mk->id)->where('semester', $semester->value)->first();
        $final = $penilaian?->isFinal() ?? false;

        $komponen = $this->komponen($kelas->unit_id, $mapel, $final ? $penilaian->bobot : null);
        $kkm = $final && $penilaian->kkm !== null ? $penilaian->kkm : $mapel->kkm;

        $santri = $this->santri($kelas->id);
        $ids = array_column($santri, 'id');

        $nilai = Nilai::query()
            ->where('mapel_kelas_id', $mk->id)
            ->where('semester', $semester->value)
            ->whereIn('santri_id', $ids === [] ? [0] : $ids)
            ->get(['santri_id', 'komponen_nilai_id', 'angka', 'deskripsi']);

        $peta = [];
        $deskripsi = [];

        foreach ($nilai as $n) {
            $peta[$n->santri_id][$n->komponen_nilai_id] = $n->angka === null ? null : (float) $n->angka;

            if ($n->deskripsi !== null && $n->deskripsi !== '') {
                $deskripsi[$n->santri_id] = $n->deskripsi;
            }
        }

        $remedial = Remedial::query()
            ->where('mapel_kelas_id', $mk->id)
            ->where('semester', $semester->value)
            ->pluck('nilai_akhir', 'santri_id')
            ->map(fn (mixed $v): float => (float) $v)
            ->all();

        $bobot = [];

        foreach ($komponen as $k) {
            $bobot[$k['id']] = $k['bobot'];
        }

        $baris = [];

        foreach ($santri as $s) {
            $angka = [];

            foreach ($komponen as $k) {
                $angka[$k['id']] = $peta[$s['id']][$k['id']] ?? null;
            }

            $hasil = HitungNilai::akhir($angka, $bobot);
            $rem = $remedial[$s['id']] ?? null;
            $rapor = $rem !== null && $hasil['akhir'] !== null ? max($hasil['akhir'], $rem) : $hasil['akhir'];

            $baris[] = [
                'santri_id' => $s['id'],
                'nis' => $s['nis'],
                'nama' => $s['nama'],
                'nilai' => $angka,
                'deskripsi' => $deskripsi[$s['id']] ?? null,
                'akhir' => $hasil['akhir'],
                'lengkap' => $hasil['lengkap'],
                'remedial' => $rem,
                'rapor' => $rapor,
                'tuntas' => HitungNilai::tuntas($rapor, $kkm),
            ];
        }

        return [
            'mapel_kelas' => $mk,
            'kelas' => $kelas,
            'mapel' => $mapel,
            'semester' => $semester,
            'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
            'komponen' => $komponen,
            'kkm' => $kkm,
            'penilaian' => $penilaian,
            'final' => $final,
            'baris' => $baris,
        ];
    }

    /**
     * Komponen aktif unit yang berlaku untuk kelompok mapel. Bila sudah final, bobot memakai snapshot.
     *
     * @param  array<int|string, int>|null  $snapshot  komponen_id => bobot
     * @return list<Komponen>
     */
    public function komponen(int $unitId, Mapel $mapel, ?array $snapshot = null): array
    {
        $query = KomponenNilai::query()->withoutGlobalScopes()->where('unit_id', $unitId)->orderBy('urutan')->orderBy('id');

        if ($snapshot !== null) {
            $query->withTrashed()->whereIn('id', array_map('intval', array_keys($snapshot)));
        } else {
            $query->whereNull('deleted_at')->where('is_aktif', true);
        }

        $hasil = [];

        foreach ($query->get() as $k) {
            if ($snapshot === null && ! $k->berlakuUntuk($mapel->kelompok)) {
                continue;
            }

            $hasil[] = [
                'id' => $k->id,
                'kode' => $k->kode,
                'nama' => $k->nama,
                'nama_arab' => $k->nama_arab,
                'bobot' => $snapshot !== null ? (int) ($snapshot[$k->id] ?? $snapshot[(string) $k->id] ?? 0) : $k->bobot,
            ];
        }

        return $hasil;
    }

    /**
     * Anggota kelas (aktif maupun yang sudah naik/lulus dari kelas ini — nilai lama tetap terbaca).
     *
     * @return list<array{id: int, nis: string, nama: string}>
     */
    public function santri(int $kelasId): array
    {
        return DB::table('kelas_santri')
            ->join('santri', 'santri.id', '=', 'kelas_santri.santri_id')
            ->where('kelas_santri.kelas_id', $kelasId)
            ->where('kelas_santri.status', '!=', StatusKelasSantri::Pindah->value)
            ->whereNull('santri.deleted_at')
            ->orderBy('santri.nama')
            ->distinct()
            ->get(['santri.id', 'santri.nis', 'santri.nama'])
            ->map(fn (object $r): array => ['id' => (int) $r->id, 'nis' => (string) $r->nis, 'nama' => (string) $r->nama])
            ->all();
    }
}
