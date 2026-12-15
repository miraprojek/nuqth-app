<?php

namespace App\Actions\Keuangan;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\SaldoAwal;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Dana;
use App\Enums\SumberJurnal;
use App\Models\Akun;
use App\Models\Jurnal;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Posting saldo awal pembukuan (SPEC §6.11) sebagai satu jurnal `saldo_awal`. Hanya boleh satu saldo awal aktif;
 * koreksi = batalkan (void) lalu posting ulang. Opsi `seimbangkan` menaruh selisih ke Aset Neto. R3.
 *
 * Input: tanggal, baris[{akun_id, saldo, dana?}], seimbangkan?
 */
final class SimpanSaldoAwal extends Action
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Posting saldo awal';
    }

    public function permission(): string
    {
        return 'keuangan.akun';
    }

    public function rules(array $input): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'baris' => ['required', 'array', 'min:1', 'max:300'],
            'baris.*.akun_id' => ['required', 'integer', 'distinct', 'exists:akun,id'],
            'baris.*.saldo' => ['required', 'integer', 'between:-1000000000000,1000000000000'],
            'baris.*.dana' => ['nullable', Rule::enum(Dana::class)],
            'seimbangkan' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ada = Jurnal::query()->withoutGlobalScopes(['unit'])->where('sumber', SumberJurnal::SaldoAwal)->where('status', Jurnal::POSTED)->first();

        if ($ada !== null) {
            throw ValidationException::withMessages(['tanggal' => "Saldo awal sudah diposting ({$ada->nomor}). Batalkan jurnal tersebut terlebih dahulu bila perlu dikoreksi."]);
        }

        $akun = Akun::query()->whereIn('id', array_column((array) $input['baris'], 'akun_id'))->get()->keyBy('id');
        $saldo = [];

        foreach ((array) $input['baris'] as $b) {
            $a = $akun[(int) $b['akun_id']];
            $saldo[] = [
                'akun_id' => $a->id,
                'normal_debit' => $a->normalDebit(),
                'saldo' => (int) $b['saldo'],
                'dana' => Dana::tryFrom((string) ($b['dana'] ?? '')) ?? Dana::TanpaPembatasan,
            ];
        }

        $draft = SaldoAwal::entri(PetaAkun::muat(), (string) $input['tanggal'], $saldo, (bool) ($input['seimbangkan'] ?? false));
        $jurnal = $this->poster->posting($draft);

        return ActionResult::ok(
            data: ['jurnal_id' => $jurnal->id, 'nomor' => $jurnal->nomor, 'total' => $jurnal->total],
            subject: $jurnal,
            before: [],
            after: ['nomor' => $jurnal->nomor, 'tanggal' => $input['tanggal'], 'total' => $jurnal->total, 'baris' => count($draft->baris)],
            message: "Saldo awal diposting ({$jurnal->nomor}, total ".Rupiah::format($jurnal->total).').',
        );
    }
}
