<?php

namespace App\Queries\Analitik;

use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\Rapor;
use App\Queries\Akademik\DataRapor;
use App\Support\Analitik\IndeksSemester;

/**
 * Nilai per santri untuk satu rombel × semester (Tahap 12D-1): rapor beku (final/terbit) dipakai apa adanya,
 * sisanya dihitung langsung dari DataRapor. Bila semua rapor rombel itu sudah beku, DataRapor tidak dipanggil.
 * Dipakai analitik lembaga, profil perkembangan, dan EWS (semester sebelumnya).
 */
final class RekapSemester
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $cache = [];

    public function __construct(private readonly DataRapor $data) {}

    /**
     * @return array<int, array{nama: string, nis: string|null, rata: float|null, mapel: list<array<string, mixed>>,
     *     kehadiran: array{sakit: int, izin: int, alpa: int}, final: bool}>
     */
    public function untuk(Kelas $kelas, Semester $semester): array
    {
        return $this->cache["{$kelas->id}-{$semester->value}"] ??= $this->hitung($kelas, $semester);
    }

    /**
     * Riwayat rombel santri pada satu jalur, diurutkan menurut indeks semester (Sem 1…12).
     *
     * @param  list<int>  $santriIds
     * @return array<int, array<int, array{kelas: Kelas, semester: Semester}>> santri_id → indeks → rombel
     */
    public function riwayat(array $santriIds, TipeRombel $jalur): array
    {
        $hasil = [];
        $rapor = Rapor::query()->withoutGlobalScopes()->whereIn('santri_id', $santriIds === [] ? [0] : $santriIds)
            ->whereHas('kelas', fn ($q) => $q->withoutGlobalScopes()->where('tipe_rombel', $jalur->value))
            ->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()->with(['unit' => fn ($u) => $u->withoutGlobalScopes(), 'tahunAjaran' => fn ($t) => $t->withoutGlobalScopes()])])
            ->get(['id', 'santri_id', 'kelas_id', 'semester']);

        foreach ($rapor as $r) {
            $indeks = self::indeks($r->kelas, $r->semester);

            if ($indeks !== null) {
                $hasil[$r->santri_id][$indeks] = ['kelas' => $r->kelas, 'semester' => $r->semester];
            }
        }

        foreach ($hasil as &$baris) {
            ksort($baris);
        }

        return $hasil;
    }

    public static function indeks(Kelas $kelas, Semester $semester): ?int
    {
        return IndeksSemester::dari($kelas->tipe_rombel, $kelas->unit->jenjang ?? null, $kelas->tingkat, $semester->value, $kelas->program);
    }

    /** @return array<int, array<string, mixed>> */
    private function hitung(Kelas $kelas, Semester $semester): array
    {
        $semua = Rapor::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->where('semester', $semester->value)->get();
        $beku = $semua->filter(fn (Rapor $r): bool => $r->status !== StatusRapor::Draft && is_array($r->data) && $r->data !== [])->keyBy('santri_id');
        $hasil = [];

        if ($semua->isEmpty() || $beku->count() < $semua->count()) {
            $rekap = $this->data->kelas($kelas, $semester);
            $final = (bool) $rekap['semua_final'];

            foreach ($rekap['santri'] as $s) {
                $hasil[$s['santri_id']] = self::baris($this->data->snapshot($rekap, $s['santri_id']), $final);
            }
        }

        foreach ($beku as $santriId => $r) {
            $hasil[$santriId] = self::baris($r->data, true);
        }

        return $hasil;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function baris(array $d, bool $final): array
    {
        return [
            'nama' => (string) ($d['santri']['nama'] ?? '–'),
            'nis' => $d['santri']['nis'] ?? null,
            'rata' => isset($d['rata']) ? (float) $d['rata'] : null,
            'mapel' => array_values($d['mapel'] ?? []),
            'kehadiran' => $d['kehadiran'] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0],
            'final' => $final,
        ];
    }
}
