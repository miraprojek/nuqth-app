<?php

namespace App\Actions\Keuangan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusBuktiTransfer;
use App\Models\BuktiTransfer;
use App\Support\Notifikasi\Peristiwa;
use Illuminate\Validation\ValidationException;

/**
 * Tolak bukti transfer (dana tidak masuk, nominal tidak cocok, bukti palsu). Tidak ada jurnal. R2.
 *
 * Input: id, alasan
 */
final class TolakBuktiTransfer extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tolak bukti transfer';
    }

    public function permission(): string
    {
        return 'pembayaran.verifikasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, BuktiTransfer::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:bukti_transfer,id'],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bukti = BuktiTransfer::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($bukti->status !== StatusBuktiTransfer::Menunggu) {
            throw ValidationException::withMessages(['id' => 'Bukti transfer ini sudah '.$bukti->status->getLabel().'.']);
        }

        [$before, $after] = $this->ubahModel($bukti, [
            'status' => StatusBuktiTransfer::Ditolak,
            'alasan_tolak' => trim((string) $input['alasan']),
            'diverifikasi_oleh' => $actor->userId,
            'diverifikasi_pada' => now(),
        ]);

        Peristiwa::pembayaranDitolak($bukti);

        return ActionResult::ok(data: ['id' => $bukti->id], subject: $bukti, before: $before, after: $after, message: 'Bukti transfer ditolak.');
    }
}
