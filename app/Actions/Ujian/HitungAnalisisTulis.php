<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSoal;
use App\Models\UjianNaskah;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;
use App\Support\Cbt\AnalisisCbt;
use App\Support\Ujian\AksesKoreksi;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Analisis butir ujian tulis PG (Tahap 12C-2, D-156): kunci dari naskah (terenkripsi), jawaban dari input/impor nilai.
 * Memakai mesin AnalisisCbt; untuk skor benar/salah, alfa Cronbach sama dengan KR-20. Hasil disimpan di jadwal. R1.
 *
 * Input: ujian_tulis_jadwal_id.
 */
final class HitungAnalisisTulis extends Action
{
    use AksesEvent;

    private const OPSI = ['A', 'B', 'C', 'D', 'E'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Analisis butir ujian tulis';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $jadwal = UjianTulisJadwal::query()->find((int) ($input['ujian_tulis_jadwal_id'] ?? 0));

        return $jadwal === null ? $actor->isSystem() || $actor->can('ujian.koreksi') || $actor->can('ujian_event.view')
            : AksesKoreksi::boleh($actor, $jadwal) && $this->bolehEvent($actor, self::event($jadwal->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return ['ujian_tulis_jadwal_id' => ['required', 'integer', 'exists:ujian_tulis_jadwal,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = UjianTulisJadwal::query()->with('mapel')->findOrFail($input['ujian_tulis_jadwal_id']);
        $kunci = UjianNaskah::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->first()->kunci_pg ?? [];

        if ($kunci === []) {
            throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Kunci PG belum diisi pada naskah jadwal ini.']);
        }

        $hasil = UjianTulisHasil::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->whereNotNull('nilai')->whereNotNull('jawaban_json')->get();

        if ($hasil->count() < 2) {
            throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Butuh jawaban PG dari minimal 2 peserta.']);
        }

        ksort($kunci);
        $soal = [];

        foreach ($kunci as $nomor => $k) {
            $soal[] = ['id' => (int) $nomor, 'nomor' => (int) $nomor, 'jenis' => JenisSoal::Pg, 'opsi' => self::OPSI, 'kunci' => [strtoupper($k)]];
        }

        $peserta = $hasil->map(function (UjianTulisHasil $h) use ($kunci): array {
            $jawab = $h->jawaban_json ?? [];
            $butir = [];

            foreach ($kunci as $nomor => $k) {
                $j = $jawab[$nomor] ?? null;
                $butir[(int) $nomor] = ['skor' => $j !== null && strtoupper($j) === strtoupper($k) ? 1.0 : 0.0, 'maks' => 1.0, 'jawaban' => $j];
            }

            return ['nilai' => (float) $h->nilai, 'butir' => $butir];
        })->values()->all();

        $analisis = [...AnalisisCbt::hitung($soal, $peserta), 'mesin' => 'tulis_pg'];
        $jadwal->forceFill(['analisis_json' => $analisis, 'analisis_pada' => Carbon::now()])->save();
        $perlu = count(array_filter($analisis['butir'], fn (array $b): bool => in_array($b['rekomendasi'], ['Ganti soal', 'Revisi soal'], true)));

        return ActionResult::ok(
            data: ['peserta' => $analisis['peserta'], 'kr20' => $analisis['reliabilitas'], 'butir' => count($soal), 'perlu_ditinjau' => $perlu],
            subject: $jadwal,
            before: [],
            after: ['peserta' => $analisis['peserta'], 'kr20' => $analisis['reliabilitas'], 'butir' => count($soal)],
            message: 'Analisis '.count($soal).' butir dari '.$analisis['peserta'].' peserta. KR-20: '.($analisis['reliabilitas'] ?? '—').'; '.$perlu.' butir perlu ditinjau.',
        );
    }
}
