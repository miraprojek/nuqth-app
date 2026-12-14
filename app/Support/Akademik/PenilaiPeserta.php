<?php

namespace App\Support\Akademik;

use App\Enums\JenisSoal;
use App\Models\Jawaban;
use App\Models\UjianPeserta;
use App\Models\UjianSoal;

/**
 * Menghitung skor peserta CBT: jawaban otomatis dinilai ulang, skor esai dari koreksi dipertahankan.
 * Bukan Action — dipanggil SelesaikanUjian, KoreksiJawaban, TutupUjian.
 */
final class PenilaiPeserta
{
    public function hitung(UjianPeserta $peserta): void
    {
        $butir = UjianSoal::query()->where('ujian_id', $peserta->ujian_id)->with('soal.opsi')->get();
        $jawaban = Jawaban::query()->where('ujian_peserta_id', $peserta->id)->get()->keyBy('soal_id');
        $skor = 0.0;
        $maks = 0;
        $perluKoreksi = false;

        foreach ($butir as $b) {
            $soal = $b->soal;

            $maks += $b->bobot;
            /** @var Jawaban|null $j */
            $j = $jawaban->get($soal->id);

            if ($soal->jenis === JenisSoal::Esai) {
                if ($j === null || $j->jawaban === null || $j->jawaban === '') {
                    $j ??= new Jawaban(['ujian_peserta_id' => $peserta->id, 'soal_id' => $soal->id]);
                    $j->fill(['skor' => 0, 'is_benar' => false])->save();
                } elseif ($j->skor === null) {
                    $perluKoreksi = true;
                }

                $skor += (float) ($j->skor ?? 0);

                continue;
            }

            $hasil = SkorJawaban::nilai($soal, $j?->jawaban, $b->bobot);

            if ($j === null) {
                $j = new Jawaban(['ujian_peserta_id' => $peserta->id, 'soal_id' => $soal->id, 'jawaban' => null]);
            }

            $j->fill(['skor' => $hasil['skor'], 'is_benar' => $hasil['benar']])->save();
            $skor += (float) $hasil['skor'];
        }

        $peserta->fill([
            'skor' => HitungNilai::bulat($skor),
            'skor_maks' => $maks,
            'nilai' => $maks === 0 ? null : HitungNilai::bulat($skor / $maks * 100),
            'perlu_koreksi' => $perluKoreksi,
        ])->save();
    }
}
