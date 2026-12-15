<?php

namespace App\Actions\Sarpras;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\PrioritasKerusakan;
use App\Enums\StatusLayanan;
use App\Models\LaporanKerusakan;
use App\Models\User;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Validation\Rule;

/**
 * Alur penanganan kerusakan: tugaskan → kerjakan → selesai (catatan + biaya) atau tolak. R1.
 * Input: laporan_kerusakan_id, aksi (tugaskan|kerjakan|selesai|tolak), petugas_id?, target_selesai?, prioritas?, catatan?, biaya?
 */
final class TanganiKerusakan extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tangani laporan kerusakan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->can('sarpras.kelola')) {
            return true;
        }

        // Petugas yang ditugaskan boleh memperbarui progres laporannya sendiri.
        $tugas = LaporanKerusakan::query()->whereKey(self::id($input, 'laporan_kerusakan_id'))->value('ditugaskan_ke');

        return $actor->userId !== null && $tugas !== null && (int) $tugas === $actor->userId && in_array($input['aksi'] ?? null, ['kerjakan', 'selesai'], true);
    }

    public function rules(array $input): array
    {
        $aksi = $input['aksi'] ?? null;

        return [
            'laporan_kerusakan_id' => ['required', 'integer', 'exists:laporan_kerusakan,id'],
            'aksi' => ['required', Rule::in(['tugaskan', 'kerjakan', 'selesai', 'tolak'])],
            'petugas_id' => [Rule::requiredIf($aksi === 'tugaskan'), 'nullable', 'integer', 'exists:users,id'],
            'target_selesai' => ['nullable', 'date_format:Y-m-d'],
            'prioritas' => ['nullable', Rule::enum(PrioritasKerusakan::class)],
            'catatan' => [Rule::requiredIf(in_array($aksi, ['selesai', 'tolak'], true)), 'nullable', 'string', 'max:2000'],
            'biaya' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $l = LaporanKerusakan::query()->lockForUpdate()->findOrFail((int) $input['laporan_kerusakan_id']);

        if (in_array($l->status, [StatusLayanan::Selesai, StatusLayanan::Ditolak], true)) {
            return ActionResult::rejected('Laporan ini sudah ditutup.');
        }

        $sebelum = ['status' => $l->status->value, 'ditugaskan_ke' => $l->ditugaskan_ke];

        switch ($input['aksi']) {
            case 'tugaskan':
                $l->forceFill(['status' => StatusLayanan::Ditugaskan, 'ditugaskan_ke' => (int) $input['petugas_id'], 'ditugaskan_pada' => now(),
                    'target_selesai' => $input['target_selesai'] ?? $l->target_selesai, 'prioritas' => $input['prioritas'] ?? $l->prioritas]);
                $petugas = User::query()->find((int) $input['petugas_id']);
                if ($petugas !== null) {
                    $this->notifikasi->kirim('persetujuan_internal', [Penerima::user($petugas)], ['jenis' => 'tugas perbaikan', 'judul' => "{$l->nomor} — {$l->judul}"],
                        ['kanal' => ['inapp', 'wa'], 'kunci' => "lk-tugas:{$l->id}:{$petugas->id}", 'subjek' => 'Tugas perbaikan']);
                }
                break;
            case 'kerjakan':
                $l->forceFill(['status' => StatusLayanan::Dikerjakan]);
                break;
            case 'selesai':
                $l->forceFill(['status' => StatusLayanan::Selesai, 'catatan_penyelesaian' => $input['catatan'], 'biaya' => $input['biaya'] ?? null, 'selesai_pada' => now()]);
                break;
            default:
                $l->forceFill(['status' => StatusLayanan::Ditolak, 'catatan_penyelesaian' => $input['catatan'], 'selesai_pada' => now()]);
        }

        $l->save();

        return ActionResult::ok(data: ['id' => $l->id], subject: $l, before: $sebelum,
            after: ['status' => $l->status->value, 'ditugaskan_ke' => $l->ditugaskan_ke, 'biaya' => $l->biaya], message: "Laporan {$l->nomor}: {$l->status->getLabel()}.");
    }
}
