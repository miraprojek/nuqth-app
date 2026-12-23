<?php

namespace App\Actions\Reward;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pegawai;
use App\Models\PegawaiBelanja;
use App\Support\Koperasi\PinBelanja;
use Illuminate\Validation\Rule;

/**
 * Buka kunci atau hapus PIN belanja pegawai (D-217). Petugas tidak bisa menentukan PIN baru; pegawai memasangnya sendiri. R2.
 *
 * Input: pegawai_id, tindakan (buka_kunci|hapus)
 */
final class ResetPinPegawai extends Action
{
    use CakupanUnit;

    public const TINDAKAN = ['buka_kunci' => 'Buka kunci (PIN tetap)', 'hapus' => 'Hapus PIN'];

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Reset PIN belanja pegawai';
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
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Pegawai::class, self::id($input, 'pegawai_id'));
    }

    public function rules(array $input): array
    {
        return ['pegawai_id' => ['required', 'integer', 'exists:pegawai,id'], 'tindakan' => ['required', Rule::in(array_keys(self::TINDAKAN))]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $b = PegawaiBelanja::query()->where('pegawai_id', (int) $input['pegawai_id'])->lockForUpdate()->first();
        $sebelum = PinBelanja::status($b);

        if ($b === null || $sebelum === 'belum') {
            return ActionResult::rejected('Pegawai ini belum punya PIN belanja.');
        }

        if ($input['tindakan'] === 'hapus') {
            PinBelanja::pasang($b, null, $actor->userId);
        } else {
            $b->forceFill(['pin_gagal' => 0, 'pin_terkunci_hingga' => null])->save();
        }

        return ActionResult::ok(data: ['status_pin' => PinBelanja::status($b)], subject: $b, before: ['status_pin' => $sebelum], after: ['status_pin' => PinBelanja::status($b), 'tindakan' => $input['tindakan']],
            message: $input['tindakan'] === 'hapus' ? 'PIN belanja dihapus. Pegawai memasang PIN baru di halaman Saldo Saya.' : 'Kunci PIN belanja dibuka.');
    }
}
