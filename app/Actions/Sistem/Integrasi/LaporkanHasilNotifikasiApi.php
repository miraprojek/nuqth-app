<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KanalNotifikasi;
use App\Enums\StatusOutbox;
use App\Models\NotifikasiOutbox;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Laporan hasil kirim dari integrasi (D-122). Hanya token yang menyewa baris itu yang boleh melapor.
 * Gagal → dicoba ulang dengan jeda 2^(n-1) menit sampai `notifikasi.maks_percobaan`. R1.
 * Input: notifikasi_outbox_id, status (terkirim|gagal), ref_penyedia?, galat?
 */
final class LaporkanHasilNotifikasiApi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Laporkan hasil notifikasi integrasi';
    }

    public function permission(): string
    {
        return 'api.poll';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isApi() && parent::authorize($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'notifikasi_outbox_id' => ['required', 'integer', 'exists:notifications_outbox,id'],
            'status' => ['required', Rule::in(['terkirim', 'gagal'])],
            'ref_penyedia' => ['nullable', 'string', 'max:191'],
            'galat' => [Rule::requiredIf(($input['status'] ?? null) === 'gagal'), 'nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $n = NotifikasiOutbox::query()->lockForUpdate()->findOrFail((int) $input['notifikasi_outbox_id']);

        if ($n->kanal !== KanalNotifikasi::Api || $n->status !== StatusOutbox::Menunggu || $n->diambil_token_id !== $actor->apiTokenId || $n->diambil_pada === null) {
            throw ValidationException::withMessages(['notifikasi_outbox_id' => 'Notifikasi ini tidak sedang disewa token Anda (ambil dulu lewat /notifikasi/ambil).']);
        }

        $percobaan = $n->percobaan + 1;

        if ($input['status'] === 'terkirim') {
            $n->forceFill(['status' => StatusOutbox::Terkirim, 'terkirim_pada' => now(), 'percobaan' => $percobaan,
                'ref_penyedia' => $input['ref_penyedia'] ?? null, 'error' => null])->save();
        } else {
            $habis = $percobaan >= max(1, (int) pengaturan('notifikasi.maks_percobaan', 5));
            $n->forceFill([
                'status' => $habis ? StatusOutbox::Gagal : StatusOutbox::Menunggu, 'percobaan' => $percobaan, 'error' => mb_substr((string) $input['galat'], 0, 500),
                'ref_penyedia' => $input['ref_penyedia'] ?? null, 'diambil_pada' => null, 'diambil_token_id' => null,
                'jadwal_kirim' => $habis ? $n->jadwal_kirim : now()->addMinutes(2 ** ($percobaan - 1)),
            ])->save();
        }

        return ActionResult::ok(data: ['id' => $n->id], subject: $n, before: ['status' => 'menunggu'], after: ['status' => $n->status->value, 'percobaan' => $percobaan],
            message: $n->status === StatusOutbox::Terkirim ? 'Hasil dicatat: terkirim.' : ($n->status === StatusOutbox::Gagal ? 'Gagal permanen setelah batas percobaan.' : 'Dijadwalkan ulang.'));
    }
}
