<?php

namespace App\Mutu\Indikator;

use App\Enums\KategoriSurveiMutu;
use App\Filament\Resources\SurveiAman\SurveiAmanResource;
use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;
use Illuminate\Support\Facades\DB;

/**
 * Rasa aman 12 bulan terakhir: rata-rata skor Survei Rasa Aman (0–100) dan survei mutu kategori "rasa aman"
 * (skala 1–5 → 0–100), ditimbang jumlah responden, dikurangi 5 per laporan perundungan yang masih terbuka
 * (maks. 30). Syarat: ≥ 10 responden.
 */
final class RasaAman extends Indicator
{
    public const MIN_RESPONDEN = 10;

    public const PENALTI_PER_LAPORAN = 5;

    public const PENALTI_MAKS = 30;

    public function key(): string
    {
        return 'rasa_aman';
    }

    public function label(): string
    {
        return 'Rasa aman';
    }

    public function rumus(): string
    {
        return 'Rata-rata Survei Rasa Aman & survei mutu "rasa aman" dikurangi 5 per laporan perundungan terbuka (maks. 30).';
    }

    public function syaratMinimum(): string
    {
        return 'Minimal 10 responden survei rasa aman dalam 12 bulan terakhir.';
    }

    public function menu(): string
    {
        return 'Survei Rasa Aman';
    }

    public function tautan(): string
    {
        return SurveiAmanResource::getUrl();
    }

    public function kumpulkan(KonteksRapor $konteks): array
    {
        $dari = $konteks->tanggal->subYear();

        $sa = DB::table('survei_aman_jawaban as j')->join('survei_aman as s', 's.id', '=', 'j.survei_aman_id')
            ->whereNull('s.deleted_at')->where('j.created_at', '>=', $dari->startOfDay())->where('j.created_at', '<=', $konteks->tanggal->endOfDay());
        $konteks->batasiUnit($sa, 's.unit_id', true);
        $a = $sa->selectRaw('count(*) as n, avg(j.skor) as rata')->first();

        $m = SurveiMutu::skala(KategoriSurveiMutu::RasaAman, $konteks);

        $lap = DB::table('laporan_perundungan')->whereNull('deleted_at')->whereIn('status', ['baru', 'ditelaah']);
        $konteks->batasiUnit($lap, 'unit_id', true);

        return [
            'responden_aman' => (int) ($a->n ?? 0),
            'rata_aman' => round((float) ($a->rata ?? 0), 2),
            'responden_mutu' => $m['responden'],
            'rata_mutu' => $m['rata'],
            'laporan_terbuka' => $lap->count(),
        ];
    }

    public function nilai(array $data): HasilIndikator
    {
        $nA = self::angka($data, 'responden_aman');
        $nM = self::angka($data, 'responden_mutu');
        $n = $nA + $nM;
        $penalti = min(self::PENALTI_MAKS, self::angka($data, 'laporan_terbuka') * self::PENALTI_PER_LAPORAN);
        $skor = $n > 0
            ? ($nA * self::angka($data, 'rata_aman') + $nM * self::skalaKePersen(max(1, self::angka($data, 'rata_mutu')))) / $n - $penalti
            : null;

        return $this->hasil(
            $skor,
            $n >= self::MIN_RESPONDEN,
            $skor === null ? 'Belum ada survei rasa aman.' : ((int) $n).' responden'.($penalti > 0 ? ', '.((int) self::angka($data, 'laporan_terbuka')).' laporan perundungan masih terbuka' : '').'.',
            'Baru '.((int) $n).' responden survei rasa aman (perlu ≥ '.self::MIN_RESPONDEN.').',
            $data,
        );
    }
}
