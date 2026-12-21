<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSoal;
use App\Enums\StatusPeserta;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Support\Akademik\AnalisisButir;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menghitung analisis butir soal ujian (p, D, pengecoh) dan menyimpannya di ujian.analisis; indeks
 * kesukaran & daya beda terakhir juga ditulis ke bank soal (SPEC §6.3). R1.
 */
final class AnalisisButirSoal extends Action
{
    use AksesUjian;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Analisis butir soal';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKelolaUjian($actor, $this->ujian($input['ujian_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', Rule::exists('ujian', 'id')->whereNull('bank_soal_id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = Ujian::query()->withoutGlobalScopes()->findOrFail($input['ujian_id']);
        $butir = $ujian->butir()->with('soal.opsi')->get();
        $peserta = UjianPeserta::query()->where('ujian_id', $ujian->id)->where('status', StatusPeserta::Selesai->value)->pluck('id');

        if ($peserta->count() < 2) {
            throw ValidationException::withMessages(['ujian_id' => 'Analisis butir butuh minimal 2 peserta yang selesai.']);
        }

        $skor = [];
        $pilihan = [];
        $bobot = $butir->pluck('bobot', 'soal_id')->all();

        foreach ($peserta as $pid) {
            $skor[$pid] = array_fill_keys(array_keys($bobot), 0.0);
        }

        foreach (Jawaban::query()->whereIn('ujian_peserta_id', $peserta)->get() as $j) {
            $b = (int) ($bobot[$j->soal_id] ?? 0);
            $skor[$j->ujian_peserta_id][$j->soal_id] = $b === 0 ? 0.0 : min(1.0, (float) $j->skor / $b);

            if (is_scalar($j->jawaban)) {
                $pilihan[$j->ujian_peserta_id][$j->soal_id] = (string) $j->jawaban;
            }
        }

        $soal = [];

        foreach ($butir as $b) {
            $s = $b->soal;

            $soal[$s->id] = $s->jenis === JenisSoal::Pg
                ? ['kunci' => $s->opsi->firstWhere('is_benar', true)?->id, 'opsi' => $s->opsi->pluck('id')->all()]
                : [];
        }

        $hasil = AnalisisButir::hitung($skor, $pilihan, $soal);
        $ujian->fill(['analisis' => $hasil, 'analisis_pada' => now()])->save();

        foreach ($hasil['butir'] as $soalId => $h) {
            Soal::query()->withoutGlobalScopes()->whereKey($soalId)->update(['indeks_kesukaran' => $h['p'], 'daya_beda' => $h['d']]);
        }

        $perluRevisi = count(array_filter($hasil['butir'], fn (array $h): bool => $h['daya_beda'] === 'buruk'));

        return ActionResult::ok(
            data: $hasil,
            subject: $ujian,
            before: [],
            after: ['peserta' => $hasil['peserta'], 'butir' => count($hasil['butir']), 'perlu_revisi' => $perluRevisi],
            message: "Analisis {$hasil['peserta']} peserta selesai; {$perluRevisi} butir perlu revisi.",
        );
    }
}
