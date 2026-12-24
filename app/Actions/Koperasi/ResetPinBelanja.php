<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BatasBelanja;
use App\Models\Santri;
use App\Support\Koperasi\PinBelanja;
use Illuminate\Validation\Rule;

/**
 * Bendahara/admin unit menghapus, mengganti, atau membuka kunci PIN belanja (D-209). Kasir tidak pernah memegang izin ini. R2.
 *
 * Input: santri_id, tindakan (buka_kunci|ganti|hapus), pin_baru?
 */
final class ResetPinBelanja extends Action
{
    use CakupanUnit;

    public const TINDAKAN = ['buka_kunci' => 'Buka kunci (PIN tetap)', 'ganti' => 'Ganti PIN', 'hapus' => 'Hapus PIN'];

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Reset PIN belanja';
    }

    public function permission(): string
    {
        return 'koperasi.pin_reset';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'tindakan' => ['required', Rule::in(array_keys(self::TINDAKAN))],
            'pin_baru' => ['nullable', 'required_if:tindakan,ganti', 'string', 'digits:6'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = (int) $input['santri_id'];
        $b = BatasBelanja::query()->where('santri_id', $id)->lockForUpdate()->first();
        $sebelum = PinBelanja::status($b);

        if ($input['tindakan'] !== 'ganti' && $sebelum === 'belum') {
            return ActionResult::rejected(istilah('santri').' ini belum punya PIN belanja.');
        }

        if ($input['tindakan'] === 'buka_kunci') {
            $b?->forceFill(['pin_gagal' => 0, 'pin_terkunci_hingga' => null])->save();
        } else {
            $b = PinBelanja::pasang($b ?? BatasBelanja::query()->create(['santri_id' => $id]), $input['tindakan'] === 'ganti' ? (string) $input['pin_baru'] : null, $actor->userId);
        }

        $sesudah = PinBelanja::status($b);

        return ActionResult::ok(data: ['status_pin' => $sesudah], subject: $b, before: ['status_pin' => $sebelum], after: ['status_pin' => $sesudah, 'tindakan' => $input['tindakan']],
            message: match ($input['tindakan']) {
                'ganti' => 'PIN belanja diganti. Sampaikan PIN baru langsung kepada '.istilah('wali').'.',
                'hapus' => 'PIN belanja dihapus.',
                default => 'Kunci PIN belanja dibuka.',
            });
    }
}
