<?php

namespace App\Actions\Koperasi;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\Koperasi;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Enums\StatusDokumen;
use App\Models\Santri;
use App\Models\TopupRequest;
use App\Support\AksesUnit;
use App\Support\Keuangan\SaldoSantri;
use Illuminate\Support\Carbon;

/**
 * Verifikasi (dana diterima → jurnal D Kas / K Utang Saldo Santri, saldo bertambah) atau tolak permintaan top-up. R2.
 *
 * Input: id, setujui (bool), akun_kas_id?, alasan? (wajib bila ditolak)
 */
final class VerifikasiTopup extends Action
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Verifikasi top-up saldo';
    }

    public function permission(): string
    {
        return 'koperasi.topup_verifikasi';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $unitId = TopupRequest::query()->whereKey(self::id($input, 'id'))->value('unit_id');

        return parent::authorize($actor, $input) && ($unitId === null || AksesUnit::boleh($actor, (int) $unitId));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:topup_request,id'],
            'setujui' => ['required', 'boolean'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'alasan' => ['required_if:setujui,false', 'nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $t = TopupRequest::query()->lockForUpdate()->findOrFail((int) $input['id']);

        if ($t->status !== StatusDokumen::Menunggu) {
            return ActionResult::rejected('Permintaan top-up ini sudah diproses.');
        }

        if (! filter_var($input['setujui'], FILTER_VALIDATE_BOOLEAN)) {
            $t->forceFill(['status' => StatusDokumen::Ditolak, 'alasan_tolak' => $input['alasan'], 'diverifikasi_oleh' => $actor->userId, 'diverifikasi_pada' => now()])->save();

            return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: ['status' => 'menunggu'], after: ['status' => 'ditolak'], message: "Top-up {$t->nomor} ditolak.");
        }

        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->lockForUpdate()->findOrFail($t->santri_id);
        $tanggal = Carbon::today()->toDateString();
        $akunKas = TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, $t->metode === 'tunai' ? MetodeBayar::Tunai : MetodeBayar::Transfer);
        $jurnal = $this->poster->posting(Koperasi::topup(PetaAkun::muat(), $tanggal, $t->unit_id, $akunKas, $t->jumlah, "Top-up saldo {$santri->nama} ({$t->nomor})", $t->id, $santri->id));
        $m = SaldoSantri::mutasi($santri->id, $t->unit_id, $tanggal, 'topup', $t->jumlah, 'topup_request', $t->id, $jurnal->id);
        $t->forceFill(['status' => StatusDokumen::Diverifikasi, 'akun_kas_id' => $akunKas, 'diverifikasi_oleh' => $actor->userId, 'diverifikasi_pada' => now(), 'jurnal_id' => $jurnal->id])->save();

        return ActionResult::ok(data: ['id' => $t->id, 'saldo' => $m->saldo_setelah], subject: $t, before: ['status' => 'menunggu'], after: ['status' => 'diverifikasi', 'saldo' => $m->saldo_setelah],
            message: "Top-up {$t->nomor} ".Rupiah::format($t->jumlah).' diverifikasi; saldo '.Rupiah::format($m->saldo_setelah).'.');
    }
}
