<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Actions\Keuangan\CatatOpnameKas;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiShift;
use App\Queries\Koperasi\RingkasanShift;
use App\Support\Koperasi\ShiftKasir;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tutup shift: hitung uang laci, bekukan kas seharusnya & selisih, tetapkan setoran (D-206). Belum ada jurnal sampai
 * diverifikasi. Pemilik shift boleh menghitung ulang selama belum diverifikasi. Pemegang izin verifikasi boleh menutup
 * shift kasir yang berhalangan, tetapi tidak boleh memverifikasinya. R2.
 *
 * Input: id, pecahan? {nominal: lembar}, kas_fisik? (bila tanpa pecahan), setoran?, akun_setoran_id?, catatan_kasir?
 */
final class TutupShift extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tutup shift kasir';
    }

    public function permission(): string
    {
        return 'koperasi.kasir';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'id');
        $kasir = $id === null ? null : DB::table('koperasi_shift')->where('id', $id)->value('kasir_id');

        return ((parent::authorize($actor, $input) && $actor->userId !== null && $kasir === $actor->userId) || $actor->can('koperasi.shift_verifikasi'))
            && $this->bolehOutletDari($actor, 'koperasi_shift', $id);
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:koperasi_shift,id'],
            'pecahan' => ['nullable', 'array'],
            'pecahan.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'kas_fisik' => ['required_without:pecahan', 'nullable', 'integer', 'min:0', 'max:10000000000'],
            'setoran' => ['nullable', 'integer', 'min:0'],
            'akun_setoran_id' => ['nullable', 'integer', Rule::exists('akun', 'id')->where('is_kas_bank', true)->where('is_header', false)->where('is_aktif', true)],
            'catatan_kasir' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $outletId = (int) DB::table('koperasi_shift')->where('id', $input['id'])->value('outlet_id');
        $outlet = ShiftKasir::kunciOutlet($outletId);
        $s = KoperasiShift::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($s->status === StatusKoperasi::Diverifikasi) {
            return ActionResult::rejected("Shift {$s->nomor} sudah diverifikasi dan tidak bisa dihitung ulang.");
        }

        $pecahan = [];

        foreach ((array) ($input['pecahan'] ?? []) as $nominal => $lembar) {
            if (in_array((int) $nominal, CatatOpnameKas::PECAHAN, true) && (int) $lembar > 0) {
                $pecahan[(int) $nominal] = (int) $lembar;
            }
        }

        $fisik = isset($input['kas_fisik']) ? (int) $input['kas_fisik'] : array_sum(array_map(fn (int $n, int $l): int => $n * $l, array_keys($pecahan), $pecahan));
        $sistem = RingkasanShift::hitung($s)['kas_sistem'];
        $selisih = $fisik - $sistem;
        $setoran = (int) ($input['setoran'] ?? 0);
        $tujuan = $setoran > 0 ? self::id($input, 'akun_setoran_id') : null;

        if ($setoran > $fisik) {
            throw ValidationException::withMessages(['setoran' => 'Setoran melebihi uang yang dihitung di laci.']);
        }

        if ($setoran > 0 && ($tujuan === null || $tujuan === $outlet->akun_kas_id)) {
            throw ValidationException::withMessages(['akun_setoran_id' => 'Pilih kas/bank tujuan setoran, selain kas outlet ini.']);
        }

        if ($selisih !== 0 && blank($input['catatan_kasir'] ?? null)) {
            throw ValidationException::withMessages(['catatan_kasir' => 'Uang laci '.mb_strtolower(RingkasanShift::teksSelisih($selisih)).'. Hitung ulang, atau tulis penjelasannya di catatan.']);
        }

        $sebelum = ['status' => $s->status->value, 'kas_fisik' => $s->kas_fisik, 'setoran' => $s->setoran];
        $s->forceFill([
            'status' => StatusKoperasi::Tutup, 'kunci_buka' => null, 'ditutup_at' => $s->ditutup_at ?? now(), 'kas_sistem' => $sistem, 'kas_fisik' => $fisik, 'selisih' => $selisih,
            'pecahan' => $pecahan === [] ? null : $pecahan, 'setoran' => $setoran, 'akun_setoran_id' => $tujuan, 'catatan_kasir' => $input['catatan_kasir'] ?? null,
            'data' => ['ditutup_oleh' => $actor->userId],
        ])->save();

        return ActionResult::ok(
            data: ['id' => $s->id, 'kas_sistem' => $sistem, 'kas_fisik' => $fisik, 'selisih' => $selisih], subject: $s, before: $sebelum,
            after: ['status' => $s->status->value, 'kas_sistem' => $sistem, 'kas_fisik' => $fisik, 'selisih' => $selisih, 'setoran' => $setoran],
            message: "Shift {$s->nomor} ditutup. Selisih: ".RingkasanShift::teksSelisih($selisih).'. Menunggu verifikasi.',
        );
    }
}
