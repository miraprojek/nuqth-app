<?php

namespace App\Actions\Koperasi;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\Koperasi;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiShift;
use App\Models\Outlet;
use App\Queries\Koperasi\RingkasanShift;
use Illuminate\Support\Carbon;

/**
 * Verifikasi shift oleh orang lain (D-206): satu jurnal untuk selisih kas dan setoran, lalu isi laporan dibekukan. R2.
 *
 * Input: id, catatan_verifikasi?
 */
final class VerifikasiShift extends Action
{
    use CakupanOutlet;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Verifikasi shift kasir';
    }

    public function permission(): string
    {
        return 'koperasi.shift_verifikasi';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOutletDari($actor, 'koperasi_shift', self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return ['id' => ['required', 'integer', 'exists:koperasi_shift,id'], 'catatan_verifikasi' => ['nullable', 'string', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = KoperasiShift::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($s->status !== StatusKoperasi::Tutup) {
            return ActionResult::rejected($s->status === StatusKoperasi::Buka ? 'Shift belum ditutup kasir.' : "Shift {$s->nomor} sudah diverifikasi.");
        }

        if ($actor->userId === null || in_array($actor->userId, [$s->kasir_id, $s->data['ditutup_oleh'] ?? null], true)) {
            return ActionResult::rejected('Shift harus diverifikasi orang lain, bukan kasir atau penutup shift ini.');
        }

        $outlet = Outlet::query()->withoutGlobalScopes()->findOrFail($s->outlet_id);
        $jurnal = null;

        if ($s->selisih !== 0 || $s->setoran > 0) {
            $jurnal = $this->poster->posting(Koperasi::shift(PetaAkun::muat(), Carbon::today()->toDateString(), $outlet->unit_id, $outlet->akun_kas_id, $s->akun_setoran_id,
                (int) $s->selisih, (int) $s->setoran, "Shift {$s->nomor} ({$outlet->nama})", $s->id));
        }

        $s->forceFill(['status' => StatusKoperasi::Diverifikasi, 'diverifikasi_oleh' => $actor->userId, 'diverifikasi_at' => now(),
            'catatan_verifikasi' => $input['catatan_verifikasi'] ?? null, 'jurnal_id' => $jurnal?->id])->save();
        $s->forceFill(['data' => [...RingkasanShift::beku($s), 'jurnal' => $jurnal?->nomor]])->save();

        return ActionResult::ok(
            data: ['id' => $s->id, 'jurnal' => $jurnal?->nomor], subject: $s, before: ['status' => 'tutup'],
            after: ['status' => 'diverifikasi', 'selisih' => $s->selisih, 'setoran' => $s->setoran, 'jurnal' => $jurnal?->nomor],
            message: "Shift {$s->nomor} diverifikasi. Setoran ".Rupiah::format((int) $s->setoran).', selisih: '.RingkasanShift::teksSelisih((int) $s->selisih).'.',
        );
    }
}
