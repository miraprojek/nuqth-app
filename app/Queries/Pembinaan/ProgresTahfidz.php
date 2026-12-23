<?php

namespace App\Queries\Pembinaan;

use App\Models\BtqSantri;
use App\Models\Santri;
use App\Models\SetoranHafalan;
use App\Models\TahfidzCapaian;
use App\Models\TahfidzTarget;
use App\Models\TasmiUjian;
use App\Support\Pembinaan\PoinDisiplin;
use App\Support\Tahfidz\HitungTahfidz;
use App\Support\Tahfidz\Mushaf;
use Illuminate\Support\Collection;

/**
 * Progres tahfidz per santri (SPEC §6.7; MCP `tahfidz_progres`, `tahfidz_santri_tertinggal` R0): capaian
 * 30 juz, target (santri mengalahkan kelas), persen seharusnya hari ini, dan status lampu lalu lintas.
 * Hanya membaca.
 */
final class ProgresTahfidz
{
    /**
     * @param  Collection<int, Santri>  $santri
     * @return array<int, array{santri_id: int, nama: string, nis: string, kelas: string|null, ayat_hafal: int, juz_penuh: int, per_juz: list<int>, persen_total: float, target: string|null, juz_target: list<int>, persen_target: float|null, persen_seharusnya: float|null, status: string, setoran_terakhir: string|null}>
     */
    public function daftar(Collection $santri): array
    {
        $ids = $santri->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $capaian = TahfidzCapaian::query()->whereIn('santri_id', $ids)->get()->keyBy('santri_id');
        $target = $this->target($santri);
        $toleransi = (float) pengaturan('tahfidz.toleransi_tertinggal', 10);
        $hasil = [];

        foreach ($santri as $s) {
            /** @var TahfidzCapaian|null $c */
            $c = $capaian->get($s->id);
            $perJuz = $c === null ? array_fill(0, Mushaf::JUMLAH_JUZ, 0) : $c->per_juz;
            $t = $target[$s->id] ?? null;
            $persenTarget = $t === null ? null : HitungTahfidz::persenTarget($perJuz, $t->juz);
            $seharusnya = $t === null ? null : HitungTahfidz::persenSeharusnya($t->mulai, $t->target_selesai, now());

            $hasil[$s->id] = [
                'santri_id' => $s->id,
                'nama' => $s->nama,
                'nis' => $s->nis,
                'kelas' => $s->kelas?->nama,
                'ayat_hafal' => $c->ayat_hafal ?? 0,
                'juz_penuh' => $c->juz_penuh ?? 0,
                'per_juz' => $perJuz,
                'persen_total' => round(($c->ayat_hafal ?? 0) * 100 / Mushaf::JUMLAH_AYAT, 1),
                'target' => $t?->labelJuz(),
                'juz_target' => $t->juz ?? [],
                'persen_target' => $persenTarget,
                'persen_seharusnya' => $seharusnya,
                'status' => self::status($persenTarget, $seharusnya, $toleransi),
                'setoran_terakhir' => $c?->setoran_terakhir?->toDateString(),
            ];
        }

        return $hasil;
    }

    /** ok = sesuai/di atas target; warn = sedikit tertinggal; danger = tertinggal; netral = tanpa target. */
    public static function status(?float $persenTarget, ?float $seharusnya, float $toleransi): string
    {
        if ($persenTarget === null || $seharusnya === null) {
            return 'netral';
        }

        $selisih = $seharusnya - $persenTarget;

        return match (true) {
            $persenTarget >= 100 || $selisih <= 0 => 'ok',
            $selisih <= $toleransi => 'warn',
            default => 'danger',
        };
    }

    /**
     * Rincian satu santri untuk raport tahfidz & halaman detail.
     *
     * @return array<string, mixed>
     */
    public function rinci(Santri $santri): array
    {
        $ringkas = $this->daftar(collect([$santri]))[$santri->id];
        $ta = PoinDisiplin::tahunAjaranAktif($santri->unit_id);

        $setoran = SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->with('audio')->where('santri_id', $santri->id)
            ->latest('tanggal')->latest('id')->limit(15)->get();
        $statistik = SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->where('santri_id', $santri->id)
            ->selectRaw('jenis, COUNT(*) AS jumlah, SUM(jumlah_ayat) AS ayat, AVG((nilai_kelancaran + nilai_tajwid) / 2) AS rata, SUM(lulus) AS lulus')
            ->groupBy('jenis')->get()->keyBy(fn (SetoranHafalan $r): string => $r->jenis->value);

        return [
            ...$ringkas,
            'tahun_ajaran_id' => $ta,
            'setoran' => $setoran,
            'statistik' => $statistik,
            'tasmi' => TasmiUjian::query()->withoutGlobalScopes(['unit', 'kelas'])->where('santri_id', $santri->id)->orderBy('juz')->orderByDesc('tanggal')->get(),
            'btq' => BtqSantri::query()->with('level')->where('santri_id', $santri->id)->whereNull('selesai')->latest('mulai')->first(),
        ];
    }

    /**
     * Target berlaku per santri pada TA aktif unitnya: target santri, atau target kelasnya.
     *
     * @param  Collection<int, Santri>  $santri
     * @return array<int, TahfidzTarget>
     */
    private function target(Collection $santri): array
    {
        $ta = [];

        foreach ($santri->pluck('unit_id')->unique() as $unit) {
            $ta[(int) $unit] = PoinDisiplin::tahunAjaranAktif((int) $unit);
        }

        $taIds = array_values(array_filter($ta));

        if ($taIds === []) {
            return [];
        }

        $semua = TahfidzTarget::query()->withoutGlobalScopes(['unit', 'kelas'])->whereIn('tahun_ajaran_id', $taIds)
            ->where(fn ($q) => $q->whereIn('santri_id', $santri->pluck('id'))->orWhereIn('kelas_id', $santri->pluck('kelas_id')->filter()))
            ->get();
        $perSantri = $semua->whereNotNull('santri_id')->keyBy('santri_id');
        $perKelas = $semua->whereNotNull('kelas_id')->keyBy('kelas_id');
        $hasil = [];

        foreach ($santri as $s) {
            $t = $perSantri->get($s->id) ?? ($s->kelas_id !== null ? $perKelas->get($s->kelas_id) : null);

            if ($t !== null && $t->tahun_ajaran_id === ($ta[$s->unit_id] ?? null)) {
                $hasil[$s->id] = $t;
            }
        }

        return $hasil;
    }
}
