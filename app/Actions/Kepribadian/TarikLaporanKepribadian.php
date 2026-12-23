<?php

namespace App\Actions\Kepribadian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\LaporanKepribadian;
use App\Support\Kepribadian\AksesKepribadian;
use App\Support\Kepribadian\PenarikanLaporan;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Menarik laporan terbit kembali ke draf; QR-nya dicabut dan wali tidak bisa mengunduhnya lagi. R2. */
final class TarikLaporanKepribadian extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tarik laporan kepribadian';
    }

    public function permission(): string
    {
        return 'kepribadian.terbit';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $l = LaporanKepribadian::query()->withoutGlobalScope('unit')->find(self::id($input, 'laporan_id'));

        return parent::authorize($actor, $input) && ($l === null || AksesKepribadian::laporan($actor, $l));
    }

    public function rules(array $input): array
    {
        return ['laporan_id' => ['required', 'integer', 'exists:laporan_kepribadian,id,deleted_at,NULL'], 'alasan' => ['required', 'string', 'min:5', 'max:200']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $l = LaporanKepribadian::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail((int) $input['laporan_id']);

        if (! $l->terbit()) {
            throw ValidationException::withMessages(['laporan_id' => 'Laporan ini belum terbit.']);
        }

        $qr = $l->dokumen_verifikasi_id;
        PenarikanLaporan::tarik(new Collection([$l]), $actor->userId, 'Laporan ditarik: '.trim((string) $input['alasan']));

        return ActionResult::ok(data: ['laporan_id' => $l->id], subject: $l, before: ['status' => 'terbit', 'dokumen_verifikasi_id' => $qr], after: ['status' => 'draf', 'alasan' => $input['alasan']], message: 'Laporan ditarik dan kembali menjadi draf.');
    }
}
