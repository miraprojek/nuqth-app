<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Enums\KehadiranUjian;
use App\Enums\StatusGiliran;
use App\Models\UjianLisanGiliran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Antrean majelis lisan (Tahap 12C-2, D-158): panggil, masuk, selesai, lewati, antre ulang, atau catat tidak hadir
 * (izin/sakit/alpa). Transisi dijaga agar status tidak melompat. R1.
 *
 * Input: ujian_lisan_giliran_id, aksi, kehadiran? (untuk aksi absen).
 */
final class UbahGiliran extends AksiMajelis
{
    private const ASAL = [
        'panggil' => [StatusGiliran::Menunggu, StatusGiliran::Dipanggil],
        'masuk' => [StatusGiliran::Menunggu, StatusGiliran::Dipanggil],
        'selesai' => [StatusGiliran::Berlangsung],
        'lewati' => [StatusGiliran::Menunggu, StatusGiliran::Dipanggil],
        'antre_ulang' => [StatusGiliran::Dilewati],
        'absen' => [StatusGiliran::Menunggu, StatusGiliran::Dipanggil, StatusGiliran::Dilewati],
    ];

    public function title(): string
    {
        return 'Ubah giliran ujian lisan';
    }

    public function rules(array $input): array
    {
        return [
            'ujian_lisan_giliran_id' => ['required', 'integer', 'exists:ujian_lisan_giliran,id'],
            'aksi' => ['required', Rule::in(array_keys(self::ASAL))],
            'kehadiran' => ['required_if:aksi,absen', 'nullable', Rule::in(['izin', 'sakit', 'alpa'])],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $g = UjianLisanGiliran::query()->with(['majelis.event', 'peserta.santri:id,nama'])->lockForUpdate()->findOrFail($input['ujian_lisan_giliran_id']);
        self::pastikanTerbuka($g->majelis);
        $aksi = (string) $input['aksi'];

        if (! in_array($g->status, self::ASAL[$aksi], true)) {
            throw ValidationException::withMessages(['aksi' => "Giliran berstatus {$g->status->getLabel()} tidak bisa di-{$aksi}."]);
        }

        $lama = $g->status->value;
        $kini = Carbon::now();
        $g->fill(match ($aksi) {
            'panggil' => ['status' => StatusGiliran::Dipanggil, 'dipanggil_pada' => $kini],
            'masuk' => ['status' => StatusGiliran::Berlangsung, 'mulai_pada' => $kini, 'kehadiran' => KehadiranUjian::Hadir->value, 'dipanggil_pada' => $g->dipanggil_pada ?? $kini],
            'selesai' => ['status' => StatusGiliran::Selesai, 'selesai_pada' => $kini],
            'lewati' => ['status' => StatusGiliran::Dilewati],
            'antre_ulang' => ['status' => StatusGiliran::Menunggu, 'posisi' => (int) UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $g->ujian_lisan_majelis_id)->max('posisi') + 1],
            default => ['status' => StatusGiliran::Selesai, 'kehadiran' => $input['kehadiran'], 'selesai_pada' => $kini, 'nilai' => null, 'nilai_skala' => null], // absen
        })->save();

        return ActionResult::ok(data: ['id' => $g->id, 'status' => $g->status->value], subject: $g, before: ['status' => $lama],
            after: ['status' => $g->status->value, 'kehadiran' => $g->kehadiran?->value], message: "{$g->peserta->santri->nama}: {$g->status->getLabel()}.");
    }
}
