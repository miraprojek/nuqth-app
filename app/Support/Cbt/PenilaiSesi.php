<?php

namespace App\Support\Cbt;

use App\Enums\JenisSoal;
use App\Enums\StatusPeserta;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;

/**
 * Penutupan & penilaian sesi CBT mesin baru (docs/referensi/cbt-an-naba.md §7.5, §8). Dipanggil Action di dalam
 * transaksi dengan baris peserta terkunci; aman diulang.
 */
final class PenilaiSesi
{
    /** Tutup sesi: DIKICK bila pelanggaran melewati batas, selain itu SELESAI. Tidak berbuat apa-apa bila sudah ditutup. */
    public static function tutup(UjianPeserta $peserta, string $alasan): bool
    {
        if (in_array($peserta->status, [StatusPeserta::Belum, StatusPeserta::Selesai, StatusPeserta::Dikick], true)) {
            return false;
        }

        $dikick = $peserta->pelanggaran > $peserta->ujian->max_pelanggaran;
        $urutan = array_column($peserta->urutan_soal_json ?? [], 'id');
        $jawaban = Jawaban::query()->where('ujian_peserta_id', $peserta->id)->get()->keyBy('soal_id');

        foreach (Soal::query()->withoutGlobalScopes()->whereIn('id', $urutan)->get() as $soal) {
            $j = $jawaban->get($soal->id) ?? new Jawaban(['ujian_peserta_id' => $peserta->id, 'soal_id' => $soal->id]);
            $bobot = (float) $soal->bobot;
            $skor = SkorCbt::skor($soal->jenis, $soal->kunci_json, $j->jawaban, $soal->mode_skor, $bobot);
            $j->fill(['skor' => $skor, 'skor_maks' => $bobot, 'is_benar' => $skor === null ? null : $skor >= $bobot]);

            if ($soal->jenis === JenisSoal::Esai && is_string($j->jawaban) && ($saran = KataKunci::saran($j->jawaban, $soal->kunci_json['kata_kunci'] ?? [], $bobot)) !== null) {
                $j->fill(['skor_saran' => $saran['skor'], 'sumber_saran' => 'kata_kunci', 'alasan_saran' => $saran['alasan']]);
            }

            $j->save();
        }

        $peserta->fill(['status' => $dikick ? StatusPeserta::Dikick : StatusPeserta::Selesai, 'selesai_pada' => now(), 'resume_hash' => null]);
        self::hitung($peserta);
        UjianKejadian::query()->create(['ujian_peserta_id' => $peserta->id, 'jenis' => $dikick ? 'dikick' : $alasan, 'pada' => now()]);

        return true;
    }

    /** Hitung ulang nilai dari `jawaban`; nilai akhir kosong selama ada esai yang belum dinilai. */
    public static function hitung(UjianPeserta $peserta): void
    {
        $baris = Jawaban::query()->where('ujian_peserta_id', $peserta->id)->whereNotNull('skor_maks')
            ->with(['soal' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'jenis'])])->get();
        [$esai, $lain] = $baris->partition(fn (Jawaban $j): bool => $j->soal->jenis === JenisSoal::Esai);
        $objektif = round((float) $lain->sum(fn (Jawaban $j): float => (float) $j->skor), 2);
        $nilaiEsai = round((float) $esai->sum(fn (Jawaban $j): float => (float) $j->skor), 2);
        $maks = round((float) $baris->sum(fn (Jawaban $j): float => (float) $j->skor_maks), 2);
        $menunggu = $esai->contains(fn (Jawaban $j): bool => $j->skor === null);

        $peserta->fill([
            'nilai_objektif' => $objektif,
            'nilai_esai' => $esai->isEmpty() ? null : $nilaiEsai,
            'skor' => round($objektif + $nilaiEsai, 2),
            'skor_maks' => $maks,
            'nilai' => $menunggu || $maks <= 0 ? null : round(($objektif + $nilaiEsai) / $maks * 100, 2),
            'perlu_koreksi' => $menunggu,
        ])->save();
    }
}
