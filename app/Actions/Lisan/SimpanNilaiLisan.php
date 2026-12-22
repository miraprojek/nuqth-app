<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Enums\KehadiranUjian;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanNilai;
use App\Support\Lisan\NilaiLisan;
use Illuminate\Validation\ValidationException;

/**
 * Nilai satu penguji untuk satu giliran (Tahap 12C-2, D-158): per aspek pada skala template pos (1 desimal), hanya
 * aspek yang ditugaskan kepadanya. Nilai giliran dihitung ulang dari semua penguji. Hanya penguji yang ditugaskan;
 * panitia memakai impor rekap atau koreksi ketua. R1.
 *
 * Input: ujian_lisan_giliran_id, nilai {kode_aspek: angka}.
 */
final class SimpanNilaiLisan extends AksiMajelis
{
    public function title(): string
    {
        return 'Simpan nilai ujian lisan';
    }

    public function rules(array $input): array
    {
        return [
            'ujian_lisan_giliran_id' => ['required', 'integer', 'exists:ujian_lisan_giliran,id'],
            'nilai' => ['required', 'array', 'min:1', 'max:10'],
            'nilai.*' => ['nullable', 'numeric', 'decimal:0,1'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $g = UjianLisanGiliran::query()->with(['majelis.event', 'majelis.pos', 'peserta.santri:id,nama'])->lockForUpdate()->findOrFail($input['ujian_lisan_giliran_id']);
        self::pastikanTerbuka($g->majelis);
        $penguji = NilaiLisan::penguji($actor, $g->majelis)
            ?? throw ValidationException::withMessages(['ujian_lisan_giliran_id' => 'Hanya penguji pos ini yang mengisi nilai.']);

        if ($g->kehadiran !== null && $g->kehadiran !== KehadiranUjian::Hadir && $g->kehadiran !== KehadiranUjian::Terlambat) {
            throw ValidationException::withMessages(['ujian_lisan_giliran_id' => 'Peserta tercatat '.$g->kehadiran->getLabel().'.']);
        }

        $t = $g->majelis->pos->template_json;
        $boleh = $penguji->aspek_kode ?: array_column($t['aspek'], 'kode');

        foreach ($input['nilai'] as $kode => $v) {
            if (! in_array($kode, $boleh, true)) {
                throw ValidationException::withMessages(["nilai.{$kode}" => "Aspek {$kode} bukan bagian Anda."]);
            }

            if ($v !== null && ((float) $v < (int) $t['skala_min'] || (float) $v > (int) $t['skala_maks'])) {
                throw ValidationException::withMessages(["nilai.{$kode}" => "Nilai harus {$t['skala_min']}–{$t['skala_maks']}."]);
            }

            $baris = ['ujian_lisan_giliran_id' => $g->id, 'ujian_lisan_penguji_id' => $penguji->id, 'aspek_kode' => (string) $kode];
            $v === null ? UjianLisanNilai::query()->where($baris)->delete() : UjianLisanNilai::query()->updateOrCreate($baris, ['nilai' => round((float) $v, 1)]);
        }

        if ($g->kehadiran === null) {
            $g->kehadiran = KehadiranUjian::Hadir;
        }

        NilaiLisan::hitung($g);

        return ActionResult::ok(data: ['nilai_skala' => $g->nilai_skala === null ? null : (float) $g->nilai_skala, 'nilai' => $g->nilai === null ? null : (float) $g->nilai],
            subject: $g, before: [], after: ['penguji' => $penguji->id, 'nilai' => $input['nilai']], message: "Nilai {$g->peserta->santri->nama} tersimpan.");
    }
}
