<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Bk\Concerns\MenerbitkanSurat;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSuratPanggilan;
use App\Models\SuratPanggilan;
use App\Support\Notifikasi\Peristiwa;
use Illuminate\Validation\ValidationException;

/**
 * Menerbitkan draf surat panggilan: memberi nomor resmi dan membuat PDF di disk privat. R2 —
 * surat resmi pondok kepada wali tidak diterbitkan agent tanpa persetujuan.
 *
 * Input: id.
 */
final class TerbitkanSuratPanggilan extends Action
{
    use CakupanUnit, MenerbitkanSurat;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terbitkan surat panggilan '.mb_strtolower(istilah('wali'));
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
        return ['id' => ['required', 'integer', 'exists:surat_panggilan,id,deleted_at,NULL']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $surat = SuratPanggilan::query()->withoutGlobalScopes(['unit', 'kelas'])->with('santri')->findOrFail((int) $input['id']);

        if ($surat->status !== StatusSuratPanggilan::Draf) {
            throw ValidationException::withMessages(['id' => 'Hanya draf yang bisa diterbitkan.']);
        }

        if ($surat->jadwal_panggil->isPast()) {
            throw ValidationException::withMessages(['id' => 'Jadwal panggilan sudah lewat; ubah jadwal pada draf terlebih dahulu.']);
        }

        $this->terbitkan($surat, $actor->userId);
        Peristiwa::suratPanggilan($surat);

        return ActionResult::ok(
            data: ['id' => $surat->id, 'nomor' => $surat->nomor],
            subject: $surat,
            before: ['status' => StatusSuratPanggilan::Draf->value],
            after: ['status' => $surat->status->value, 'nomor' => $surat->nomor],
            message: "Surat {$surat->nomor} untuk {$surat->santri->nama} diterbitkan.",
        );
    }
}
