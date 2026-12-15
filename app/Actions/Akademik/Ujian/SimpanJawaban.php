<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Jawaban;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan satu jawaban CBT secara real-time (tiap klik/ketik, debounced di layar). R1.
 *
 * Sengaja tidak menulis audit log per jawaban (mengembalikan "tidak ada perubahan" untuk audit): tabel
 * `jawaban` sendiri adalah catatan lengkap, dan ratusan baris audit per peserta tidak berguna (D-060).
 */
final class SimpanJawaban extends Action
{
    use KonteksPeserta;

    /** Toleransi jaringan setelah batas waktu (detik). */
    public const TOLERANSI = 20;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jawaban CBT';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $this->bolehPeserta($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'peserta_id' => ['required', 'integer'],
            'sesi_id' => ['required', 'string', 'max:100'],
            'soal_id' => ['required', 'integer'],
            'jawaban' => ['present'],
            'jawaban.*' => ['nullable'],
            'ragu' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $peserta = $this->pesertaAktif($actor, $input);

        if ($peserta->batas_pada !== null && now()->gt($peserta->batas_pada->copy()->addSeconds(self::TOLERANSI))) {
            throw ValidationException::withMessages(['peserta_id' => 'Waktu ujian sudah habis.']);
        }

        if (! in_array((int) $input['soal_id'], array_map('intval', (array) $peserta->urutan_soal), true)) {
            throw ValidationException::withMessages(['soal_id' => 'Soal bukan bagian dari ujian ini.']);
        }

        $nilai = $input['jawaban'];

        if (is_string($nilai)) {
            $nilai = mb_substr($nilai, 0, 10000);
        } elseif (is_array($nilai)) {
            $nilai = array_slice($nilai, 0, 20, true);
        }

        Jawaban::query()->updateOrCreate(
            ['ujian_peserta_id' => $peserta->id, 'soal_id' => (int) $input['soal_id']],
            ['jawaban' => $nilai, 'ragu' => (bool) ($input['ragu'] ?? false)],
        );

        return ActionResult::ok(data: ['tersimpan' => now()->format('H:i:s'), 'sisa_detik' => $peserta->sisaDetik()], before: [], after: []);
    }
}
