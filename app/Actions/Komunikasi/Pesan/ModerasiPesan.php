<?php

namespace App\Actions\Komunikasi\Pesan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Pesan;
use App\Models\PesanLaporan;
use Illuminate\Validation\Rule;

/**
 * Tindak laporan pesan: sembunyikan (isi tetap tersimpan untuk bukti, tidak dihapus) atau abaikan. R2.
 * Input: pesan_laporan_id, aksi (sembunyikan|abaikan), catatan?
 */
final class ModerasiPesan extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Moderasi pesan';
    }

    public function permission(): string
    {
        return 'pesan.moderasi';
    }

    public function rules(array $input): array
    {
        return [
            'pesan_laporan_id' => ['required', 'integer', 'exists:pesan_laporan,id'],
            'aksi' => ['required', Rule::in(['sembunyikan', 'abaikan'])],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $l = PesanLaporan::query()->lockForUpdate()->findOrFail((int) $input['pesan_laporan_id']);
        $sembunyi = $input['aksi'] === 'sembunyikan';

        if ($sembunyi) {
            Pesan::query()->whereKey($l->pesan_id)->update(['disembunyikan' => true, 'disembunyikan_oleh' => $actor->userId, 'alasan_sembunyi' => mb_substr($l->alasan, 0, 255)]);
        }

        // Semua laporan atas pesan yang sama ikut selesai.
        PesanLaporan::query()->where('pesan_id', $l->pesan_id)->where('status', StatusLayanan::Baru->value)->update([
            'status' => $sembunyi ? StatusLayanan::Ditindak->value : StatusLayanan::Diabaikan->value,
            'ditinjau_oleh' => $actor->userId, 'ditinjau_pada' => now(), 'catatan' => $input['catatan'] ?? null,
        ]);

        return ActionResult::ok(data: ['pesan_id' => $l->pesan_id], subject: $l, before: ['status' => 'baru'], after: ['aksi' => $input['aksi']],
            message: $sembunyi ? 'Pesan disembunyikan.' : 'Laporan diabaikan.');
    }
}
