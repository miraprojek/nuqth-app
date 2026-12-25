<?php

namespace App\Actions\Dokumen;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\GajiSlip;
use App\Models\Pembayaran;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/**
 * Mencatat unduhan dokumen keuangan (kwitansi berisi data santri, laporan keuangan) agar jejak aksesnya
 * ada di audit (pola D-063). Dokumen dibuat di luar Action (hanya baca). R1.
 *
 * Input: jenis (kwitansi|laporan), pembayaran_id? | laporan?, format?
 */
final class CatatUnduhKeuangan extends Action
{
    public const KWITANSI = 'kwitansi';

    public const LAPORAN = 'laporan';

    public const SLIP_GAJI = 'slip_gaji';

    public const KWITANSI_DONASI = 'kwitansi_donasi';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unduh dokumen keuangan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        if (($input['jenis'] ?? null) === self::KWITANSI) {
            $p = Pembayaran::query()->withoutGlobalScopes(['unit'])->find(self::id($input, 'pembayaran_id'));

            return $actor->can('pembayaran.view') && ($p === null || AksesUnit::boleh($actor, $p->unit_id));
        }

        if (($input['jenis'] ?? null) === self::SLIP_GAJI) {
            $slip = GajiSlip::query()->with(['pegawai' => fn ($q) => $q->withoutGlobalScopes()])->find(self::id($input, 'gaji_slip_id'));

            if ($slip !== null && $actor->userId !== null && $slip->pegawai?->user_id === $actor->userId) {
                return true; // slip milik sendiri
            }

            return $actor->can('gaji.view') && ($slip === null || AksesUnit::boleh($actor, $slip->pegawai?->unit_id) || $slip->pegawai?->unit_id === null);
        }

        if (($input['jenis'] ?? null) === self::KWITANSI_DONASI) {
            return $actor->can('donasi.view');
        }

        return $actor->can('keuangan.laporan');
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in([self::KWITANSI, self::LAPORAN, self::SLIP_GAJI, self::KWITANSI_DONASI])],
            'gaji_slip_id' => ['required_if:jenis,'.self::SLIP_GAJI, 'nullable', 'integer', 'exists:gaji_slip,id'],
            'donasi_id' => ['required_if:jenis,'.self::KWITANSI_DONASI, 'nullable', 'integer', 'exists:donasi,id'],
            'pembayaran_id' => ['required_if:jenis,'.self::KWITANSI, 'nullable', 'integer', 'exists:pembayaran,id'],
            'laporan' => ['required_if:jenis,'.self::LAPORAN, 'nullable', 'string', 'max:40'],
            'format' => ['nullable', Rule::in(['pdf', 'xlsx'])],
            'filter' => ['nullable', 'array'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        return ActionResult::ok(
            data: ['jenis' => $input['jenis']],
            before: [],
            after: array_filter([
                'jenis' => $input['jenis'],
                'pembayaran_id' => $input['pembayaran_id'] ?? null,
                'gaji_slip_id' => $input['gaji_slip_id'] ?? null,
                'donasi_id' => $input['donasi_id'] ?? null,
                'laporan' => $input['laporan'] ?? null,
                'format' => $input['format'] ?? null,
                'filter' => $input['filter'] ?? null,
            ]),
            message: 'Unduhan dicatat.',
        );
    }
}
