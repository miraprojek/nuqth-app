<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSuratPanggilan;
use App\Models\SuratPanggilan;
use App\Models\TindakanSantri;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat hasil pertemuan dengan wali dan menutup surat panggilan; tindakan disiplin terkait ikut selesai. R1.
 *
 * Input: id, kehadiran_wali (hadir|diwakilkan|tidak_hadir), hasil_pertemuan.
 */
final class CatatHasilPanggilan extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat hasil panggilan '.mb_strtolower(istilah('wali'));
    }

    public function permission(): string
    {
        return 'bk.surat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, SuratPanggilan::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:surat_panggilan,id,deleted_at,NULL'],
            'kehadiran_wali' => ['required', Rule::in(['hadir', 'diwakilkan', 'tidak_hadir'])],
            'hasil_pertemuan' => ['required', 'string', 'min:5', 'max:3000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $surat = SuratPanggilan::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);

        if (! in_array($surat->status, [StatusSuratPanggilan::Terbit, StatusSuratPanggilan::Terkirim], true)) {
            throw ValidationException::withMessages(['id' => 'Hasil hanya bisa dicatat untuk surat yang sudah terbit.']);
        }

        [$before, $after] = $this->ubahModel($surat, [
            'status' => StatusSuratPanggilan::Selesai,
            'kehadiran_wali' => $input['kehadiran_wali'],
            'hasil_pertemuan' => trim((string) $input['hasil_pertemuan']),
        ]);

        TindakanSantri::query()->withoutGlobalScopes(['unit', 'kelas'])->where('surat_panggilan_id', $surat->id)
            ->update(['status' => 'selesai', 'updated_by' => $actor->userId]);

        return ActionResult::ok(
            data: ['id' => $surat->id],
            subject: $surat,
            before: $before,
            after: $after,
            message: "Hasil panggilan surat {$surat->nomor} dicatat.",
        );
    }
}
