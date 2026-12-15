<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLaporanKeamanan;
use App\Models\LaporanKeamananKelas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Laporan keamanan kelas diteruskan ke BK atau diselesaikan dengan catatan tindak lanjut (SPEC §6.4). R1.
 *
 * Input: laporan_id, status (diteruskan_bk|selesai), tindak_lanjut (wajib bila selesai).
 */
final class TindakLanjutLaporanKeamanan extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tindak lanjut laporan keamanan kelas';
    }

    public function permission(): string
    {
        return 'keamanan_kelas.tindak_lanjut';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, LaporanKeamananKelas::class, self::id($input, 'laporan_id'));
    }

    public function rules(array $input): array
    {
        return [
            'laporan_id' => ['required', 'integer', 'exists:laporan_keamanan_kelas,id'],
            'status' => ['required', Rule::in([StatusLaporanKeamanan::DiteruskanBk->value, StatusLaporanKeamanan::Selesai->value])],
            'tindak_lanjut' => ['nullable', 'required_if:status,selesai', 'string', 'max:2000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $laporan = LaporanKeamananKelas::query()->withoutGlobalScopes()->findOrFail((int) $input['laporan_id']);
        $tujuan = StatusLaporanKeamanan::from((string) $input['status']);

        if ($laporan->status === StatusLaporanKeamanan::Selesai) {
            throw ValidationException::withMessages(['status' => 'Laporan sudah selesai.']);
        }

        if ($laporan->status === $tujuan) {
            throw ValidationException::withMessages(['status' => 'Laporan sudah berstatus '.$tujuan->getLabel().'.']);
        }

        [$before, $after] = $this->ubahModel($laporan, [
            'status' => $tujuan,
            'ditangani_oleh' => $actor->userId,
            'ditangani_pada' => now(),
            'tindak_lanjut' => ($input['tindak_lanjut'] ?? null) ?: $laporan->tindak_lanjut,
        ]);

        return ActionResult::ok(
            data: ['id' => $laporan->id, 'status' => $tujuan->value],
            subject: $laporan,
            before: $before,
            after: $after,
            message: 'Laporan '.mb_strtolower($tujuan->getLabel()).'.',
        );
    }
}
