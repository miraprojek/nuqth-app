<?php

namespace App\Mutu;

use App\Agent\Actor;
use App\Checkers\HasilKerja;
use App\Checkers\PenandaKerja;
use App\Enums\KategoriMutu;
use App\Kinerja\RaporKinerjaUstadz;
use App\Models\RaporPondokSnapshot;

/**
 * Evaluasi Mudir (SPEC §6.9): kepatuhan ustadz (dari Rapor Kinerja Ustadz), antrean pekerjaan lembaga
 * (mesin penanda kerja, tanpa antrean pribadi), dan tren skor Rapor Pondok dari snapshot harian.
 */
final class EvaluasiMudir
{
    /** Antrean pribadi tidak relevan untuk evaluasi lembaga. */
    private const PRIBADI = ['pesan', 'pemberitahuan', 'disposisi', 'sesi_belum_diabsen', 'jurnal_kosong'];

    public function __construct(private readonly RaporKinerjaUstadz $kinerja, private readonly PenandaKerja $penanda) {}

    /**
     * @return array{ustadz: int, rata: int|null, perlu_pembinaan: list<array<string, mixed>>, komponen: array<string, float|null>,
     *     administrasi: float|null, antrean: list<HasilKerja>, tren: list<array{tanggal: string, skor: int|null}>}
     */
    public function ringkas(Actor $actor, KonteksRapor $konteks): array
    {
        $rapor = $this->kinerja->semua($konteks);
        $berskor = array_values(array_filter($rapor, fn (array $r): bool => $r['skor'] !== null));

        $komponen = [];
        foreach (array_keys(RaporKinerjaUstadz::BOBOT) as $k) {
            $ada = array_values(array_filter(array_column(array_column($rapor, 'komponen'), $k), fn (mixed $v): bool => $v !== null));
            $komponen[$k] = $ada === [] ? null : round(array_sum($ada) / count($ada), 1);
        }

        $adminTotal = array_sum(array_column($rapor, 'administrasi_total'));

        $perlu = array_values(array_filter($berskor, fn (array $r): bool => $r['skor'] < KategoriMutu::AMBANG_PENGUATAN));
        usort($perlu, fn (array $a, array $b): int => $a['skor'] <=> $b['skor']);

        return [
            'ustadz' => count($rapor),
            'rata' => $berskor === [] ? null : (int) round(array_sum(array_column($berskor, 'skor')) / count($berskor)),
            'perlu_pembinaan' => array_slice($perlu, 0, 10),
            'komponen' => $komponen,
            'administrasi' => $adminTotal > 0 ? round(array_sum(array_column($rapor, 'administrasi')) / $adminTotal * 100, 1) : null,
            'antrean' => array_values(array_filter($this->penanda->untuk($actor), fn (HasilKerja $h): bool => ! in_array($h->key, self::PRIBADI, true))),
            'tren' => RaporPondokSnapshot::query()->where('cakupan', $konteks->cakupan())->orderByDesc('tanggal')->limit(30)->get(['tanggal', 'skor'])
                ->reverse()->map(fn (RaporPondokSnapshot $s): array => ['tanggal' => $s->tanggal->toDateString(), 'skor' => $s->skor])->values()->all(),
        ];
    }
}
