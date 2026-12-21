<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSoal;
use App\Enums\StatusPeserta;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Models\UjianPeserta;
use App\Support\Cbt\AnalisisCbt;
use Illuminate\Validation\ValidationException;

/** Menghitung analisis butir dari sesi SELESAI/DIKICK dan menyimpannya di `ujian.analisis`. Bisa diulang kapan saja. R1. */
final class HitungAnalisisButir extends Action
{
    use KelolaJadwal;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Hitung analisis butir CBT';
    }

    public function permission(): string
    {
        return 'ujian.koreksi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehJadwal($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', self::jadwalAda()]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = self::jadwalTerkunci((int) $input['ujian_id']);
        $peserta = $ujian->peserta()->whereIn('status', [StatusPeserta::Selesai->value, StatusPeserta::Dikick->value])->with(['jawaban' => fn ($q) => $q->whereNotNull('skor_maks')])->orderBy('id')->get();

        if ($peserta->isEmpty()) {
            throw ValidationException::withMessages(['ujian_id' => 'Belum ada peserta yang selesai.']);
        }

        $soal = Soal::query()->withoutGlobalScopes()->whereIn('id', $peserta->flatMap(fn (UjianPeserta $p) => $p->jawaban->pluck('soal_id'))->unique())->orderBy('nomor')->orderBy('id')->get();
        $hasil = AnalisisCbt::hitung(
            array_values($soal->map(fn (Soal $s): array => [
                'id' => $s->id,
                'nomor' => (int) $s->nomor,
                'jenis' => $s->jenis,
                'opsi' => in_array($s->jenis, [JenisSoal::Pg, JenisSoal::PgKompleks], true) ? array_column((array) $s->opsi_json, 'k') : [],
                'kunci' => in_array($s->jenis, [JenisSoal::Pg, JenisSoal::PgKompleks], true) ? array_values((array) $s->kunci_json) : [],
            ])->all()),
            array_values($peserta->map(fn (UjianPeserta $p): array => [
                'nilai' => (float) $p->skor / max(0.01, (float) $p->skor_maks) * 100,
                'butir' => $p->jawaban->mapWithKeys(fn (Jawaban $j): array => [$j->soal_id => ['skor' => $j->skor === null ? null : (float) $j->skor, 'maks' => (float) $j->skor_maks, 'jawaban' => $j->jawaban]])->all(),
            ])->all()),
        );
        $ujian->fill(['analisis' => $hasil, 'analisis_pada' => now()])->save();

        return ActionResult::ok(
            data: $hasil,
            subject: $ujian,
            before: [],
            after: ['peserta' => $hasil['peserta'], 'reliabilitas' => $hasil['reliabilitas']],
            warnings: $peserta->contains(fn (UjianPeserta $p): bool => $p->perlu_koreksi) ? ['Sebagian uraian belum dinilai, jadi butir itu dihitung dari yang sudah dinilai saja.'] : [],
            message: "Analisis dihitung dari {$hasil['peserta']} peserta.",
        );
    }
}
