<?php

namespace App\Queries\Kurikulum;

use App\Enums\JalurKurikulum;
use App\Enums\Semester;
use App\Models\Kelas;
use App\Models\Silabus;
use App\Models\SilabusButir;
use App\Models\SilabusPemetaan;
use App\Models\TahunAjaran;
use Illuminate\Database\Eloquent\Collection;

/**
 * Silabus yang berlaku untuk satu tingkat, mapel, dan semester (Tahap 12B, D-140). Kelas biasa & formal memakai
 * silabusnya sendiri; kelas intensif memakai pemetaan (6 Int Sem 1 → Kelas V, Sem 2 → Kelas VI, dst.).
 * Tahun ajaran dicocokkan lewat nama periode.
 *
 * @phpstan-type Sumber array{silabus: Silabus, semester: int|null, label: string, catatan: string|null}
 * @phpstan-type Peta array{silabus: Silabus|null, sumber: list<Sumber>, butir: Collection<int, SilabusButir>}
 */
final class PetaSilabus
{
    /** @var array<string, array{silabus: Collection<int, Silabus>, pemetaan: Collection<int, SilabusPemetaan>}> */
    private array $muatan = [];

    /**
     * Muat silabus banyak mapel sekaligus (tiga kueri), dipakai halaman ringkasan & Dasbor Capaian.
     *
     * @param  list<int>  $mapelIds
     */
    public function muat(string $tahunAjaran, array $mapelIds): self
    {
        $silabus = Silabus::query()->withoutGlobalScopes()->with('butir')->whereIn('mapel_id', $mapelIds)->where('tahun_ajaran', $tahunAjaran)->orderByDesc('tingkat')->get();
        $pemetaan = SilabusPemetaan::query()->whereIn('mapel_id', $mapelIds)->where('tahun_ajaran', $tahunAjaran)->orderBy('urutan')->orderBy('id')->get();

        foreach ($mapelIds as $id) {
            $this->muatan["{$tahunAjaran}|{$id}"] = ['silabus' => $silabus->where('mapel_id', $id)->keyBy('id'), 'pemetaan' => $pemetaan->where('mapel_id', $id)->values()];
        }

        return $this;
    }

    /** @return Peta */
    public function untukKelas(Kelas $kelas, int $mapelId, Semester $semester): array
    {
        $ta = (string) TahunAjaran::query()->withoutGlobalScopes()->whereKey($kelas->tahun_ajaran_id)->value('nama');

        return $this->untuk($mapelId, $ta, JalurKurikulum::dariKelas($kelas), $kelas->tingkat, $semester);
    }

    /** @return Peta */
    public function untuk(int $mapelId, string $tahunAjaran, JalurKurikulum $jalur, int $tingkat, Semester $semester): array
    {
        $kunci = "{$tahunAjaran}|{$mapelId}";

        if (! isset($this->muatan[$kunci])) {
            $this->muat($tahunAjaran, [$mapelId]);
        }

        ['silabus' => $silabus, 'pemetaan' => $pemetaan] = $this->muatan[$kunci];
        $sendiri = $silabus->first(fn (Silabus $s): bool => $s->jalur === $jalur && $s->tingkat <= $tingkat && $s->tingkat_akhir >= $tingkat);
        $sumber = $jalur === JalurKurikulum::Intensif ? $this->pemetaan($silabus, $pemetaan, $tingkat, $semester) : [];

        if ($sumber === [] && $sendiri !== null) {
            $sumber = [['silabus' => $sendiri, 'semester' => $semester->value, 'label' => $sendiri->labelTingkat(), 'catatan' => null]];
        }

        $butir = new Collection;

        foreach ($sumber as $s) {
            // Butir tanpa semester (CP satu fase) berlaku di kedua semester.
            $butir = $butir->merge($s['silabus']->butir->filter(fn (SilabusButir $b): bool => $s['semester'] === null || $b->semester === null || $b->semester === $s['semester']));
        }

        return ['silabus' => $sendiri, 'sumber' => $sumber, 'butir' => $butir];
    }

    /**
     * @param  Collection<int, Silabus>  $silabus
     * @param  Collection<int, SilabusPemetaan>  $pemetaan
     * @return list<Sumber>
     */
    private function pemetaan(Collection $silabus, Collection $pemetaan, int $tingkat, Semester $semester): array
    {
        $hasil = [];

        foreach ($pemetaan->where('tingkat', $tingkat)->where('semester', $semester->value) as $p) {
            $asal = $silabus->get($p->silabus_id);

            if ($asal === null) {
                continue;
            }

            $hasil[] = [
                'silabus' => $asal,
                'semester' => $p->semester_sumber,
                'label' => $asal->labelTingkat().($p->semester_sumber === null ? ' (seluruh materi)' : ' semester '.Semester::from($p->semester_sumber)->getLabel()),
                'catatan' => $p->catatan,
            ];
        }

        return $hasil;
    }
}
