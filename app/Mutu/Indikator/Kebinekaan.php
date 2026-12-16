<?php

namespace App\Mutu\Indikator;

use App\Enums\KategoriSurveiMutu;
use App\Filament\Resources\Survei\SurveiResource;
use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;

/**
 * Kebinekaan & akhlak sosial: rata-rata jawaban skala (1–5 → 0–100) survei mutu kategori "kebinekaan"
 * 12 bulan terakhir. Syarat: ≥ 10 responden.
 */
final class Kebinekaan extends Indicator
{
    public const MIN_RESPONDEN = 10;

    public function key(): string
    {
        return 'kebinekaan';
    }

    public function label(): string
    {
        return 'Kebinekaan & akhlak sosial';
    }

    public function rumus(): string
    {
        return 'Rata-rata jawaban skala survei kebinekaan/akhlak sosial (1–5 diubah ke 0–100).';
    }

    public function syaratMinimum(): string
    {
        return 'Minimal 10 responden survei yang ditandai "Kebinekaan & akhlak sosial" dalam 12 bulan terakhir.';
    }

    public function menu(): string
    {
        return 'Survei';
    }

    public function tautan(): string
    {
        return SurveiResource::getUrl();
    }

    public function kumpulkan(KonteksRapor $konteks): array
    {
        return SurveiMutu::skala(KategoriSurveiMutu::Kebinekaan, $konteks);
    }

    public function nilai(array $data): HasilIndikator
    {
        $n = (int) self::angka($data, 'responden');
        $skor = $n > 0 ? self::skalaKePersen(max(1, self::angka($data, 'rata'))) : null;

        return $this->hasil(
            $skor,
            $n >= self::MIN_RESPONDEN,
            $skor === null ? 'Belum ada survei kebinekaan.' : $n.' responden, rata-rata '.number_format(self::angka($data, 'rata'), 2, ',', '.').' dari 5.',
            'Baru '.$n.' responden survei kebinekaan (perlu ≥ '.self::MIN_RESPONDEN.').',
            $data,
        );
    }
}
