<?php

namespace App\Actions\Dokumen;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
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

        return $actor->can('keuangan.laporan');
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in([self::KWITANSI, self::LAPORAN])],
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
                'laporan' => $input['laporan'] ?? null,
                'format' => $input['format'] ?? null,
                'filter' => $input['filter'] ?? null,
            ]),
            message: 'Unduhan dicatat.',
        );
    }
}
