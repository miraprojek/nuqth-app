<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSop;
use App\Models\Sop;
use App\Models\SopVersi;
use App\Support\Dokumen\BerkasPrivat;
use Illuminate\Validation\Rule;

/**
 * Terbitkan versi baru SOP: nomor versi naik otomatis, versi lama tetap tersimpan (riwayat tidak diubah),
 * SOP menjadi Berlaku dengan versi ini (SPEC §6.9 "SOP + versi dokumen"). Versi baru wajib dikonfirmasi ulang oleh sasarannya (D-222). R2.
 */
final class TerbitkanVersiSop extends Action
{
    use CakupanUnit;

    /** Folder berkas PDF di disk `local`. */
    public const UNGGAHAN = 'sop-berkas';

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terbitkan versi SOP';
    }

    public function permission(): string
    {
        return 'mutu.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Sop::class, self::id($input, 'sop_id'));
    }

    public function rules(array $input): array
    {
        return [
            'sop_id' => ['required', 'integer', 'exists:sop,id'],
            'isi' => ['required', 'string', 'max:20000'],
            'catatan_perubahan' => ['nullable', 'string', 'max:500'],
            'berkas' => ['nullable', 'string', 'max:255', Rule::unique('sop_versi', 'berkas')],
            'berlaku_mulai' => ['required', 'date_format:Y-m-d'],
            'dokumen_resmi_id' => ['nullable', 'integer', Rule::exists('dokumen_resmi', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $berkas = isset($input['berkas']) ? BerkasPrivat::periksa($input['berkas'], self::UNGGAHAN, ['application/pdf'], kunci: 'berkas')['path'] : null;
        $sop = Sop::query()->lockForUpdate()->findOrFail((int) $input['sop_id']);
        $versi = (int) SopVersi::query()->where('sop_id', $sop->id)->max('versi') + 1;
        $before = ['status' => $sop->status->value, 'versi_berlaku' => $sop->versi_berlaku];

        $v = SopVersi::query()->create([
            'sop_id' => $sop->id, 'versi' => $versi, 'isi' => $input['isi'], 'berkas' => $berkas, 'catatan_perubahan' => $input['catatan_perubahan'] ?? null,
            'berlaku_mulai' => $input['berlaku_mulai'], 'disahkan_oleh' => $actor->userId, 'dokumen_resmi_id' => $input['dokumen_resmi_id'] ?? null,
        ]);
        $sop->forceFill(['versi_berlaku' => $versi, 'status' => StatusSop::Berlaku, 'alasan_cabut' => null])->save();

        return ActionResult::ok(data: ['id' => $v->id, 'versi' => $versi], subject: $sop, before: $before, after: ['status' => 'berlaku', 'versi_berlaku' => $versi, 'berkas' => $berkas !== null],
            message: 'SOP '.$sop->kode.' versi '.$versi.' berlaku mulai '.$v->berlaku_mulai->translatedFormat('j F Y').'.');
    }
}
