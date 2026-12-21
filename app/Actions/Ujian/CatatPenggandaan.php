<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKelayakan;
use App\Enums\StatusNaskah;
use App\Models\UjianNaskah;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bagian penggandaan mencatat naskah yang disetujui sudah dicetak (Tahap 12C-2, D-153). Jumlah bawaan = peserta
 * rombel jadwal + 5 % cadangan (minimal 2). R1.
 *
 * Input: ujian_naskah_id, jumlah_cetak?.
 */
final class CatatPenggandaan extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat penggandaan naskah';
    }

    public function permission(): string
    {
        return 'ujian_naskah.gandakan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $naskah = UjianNaskah::query()->with('jadwal')->find($input['ujian_naskah_id'] ?? 0);

        return parent::authorize($actor, $input) && $this->bolehEvent($actor, $naskah === null ? null : self::event($naskah->jadwal->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return ['ujian_naskah_id' => ['required', 'integer', 'exists:ujian_naskah,id'], 'jumlah_cetak' => ['nullable', 'integer', 'min:1', 'max:5000']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $naskah = UjianNaskah::query()->with('jadwal.mapel')->findOrFail($input['ujian_naskah_id']);
        $event = self::event($naskah->jadwal->ujian_event_id) ?? throw ValidationException::withMessages(['ujian_naskah_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event, 'ujian_naskah_id');

        if (! $naskah->status->siapCetak()) {
            throw ValidationException::withMessages(['ujian_naskah_id' => 'Hanya naskah yang sudah disetujui penelaah yang boleh digandakan.']);
        }

        $jumlah = (int) ($input['jumlah_cetak'] ?? self::jumlahBawaan($naskah));
        $riwayat = $naskah->riwayat ?? [];
        $riwayat[] = ['status' => StatusNaskah::Digandakan->value, 'catatan' => "{$jumlah} eksemplar", 'pada' => now()->toIso8601String(), 'oleh' => $actor->userId];
        $sebelum = $naskah->only(['jumlah_cetak']) + ['status' => $naskah->status->value];
        $naskah->update(['status' => StatusNaskah::Digandakan, 'jumlah_cetak' => $jumlah, 'riwayat' => $riwayat]);

        return ActionResult::ok(data: ['id' => $naskah->id, 'jumlah_cetak' => $jumlah], subject: $naskah, before: $sebelum,
            after: ['status' => 'digandakan', 'jumlah_cetak' => $jumlah], message: "Naskah {$naskah->jadwal->mapel->nama} digandakan {$jumlah} eksemplar.");
    }

    public static function jumlahBawaan(UjianNaskah $naskah): int
    {
        $peserta = DB::table('ujian_event_peserta as p')->join('ujian_tulis_jadwal_kelas as jk', 'jk.kelas_id', '=', 'p.kelas_id')
            ->where('jk.ujian_tulis_jadwal_id', $naskah->ujian_tulis_jadwal_id)->where('p.ujian_event_id', $naskah->jadwal->ujian_event_id)
            ->where('p.status_kelayakan', '!=', StatusKelayakan::Ditangguhkan->value)->count();

        return $peserta + max(2, (int) ceil($peserta * 0.05));
    }
}
