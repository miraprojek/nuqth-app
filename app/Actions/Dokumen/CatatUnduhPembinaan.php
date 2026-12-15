<?php

namespace App\Actions\Dokumen;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use App\Models\SuratPanggilan;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Validation\Rule;

/**
 * Mencatat unduhan dokumen pembinaan berisi data pribadi (Surat Panggilan Wali, Raport Tahfidz) agar jejak
 * akses ada di audit (pola D-063). Dokumen dibuat di luar Action (hanya baca). R1.
 *
 * Input: jenis (surat_panggilan|raport_tahfidz), surat_panggilan_id? | santri_id?.
 */
final class CatatUnduhPembinaan extends Action
{
    public const SURAT_PANGGILAN = 'surat_panggilan';

    public const RAPORT_TAHFIDZ = 'raport_tahfidz';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unduh dokumen pembinaan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        if (($input['jenis'] ?? null) === self::SURAT_PANGGILAN) {
            $s = SuratPanggilan::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'surat_panggilan_id'));

            return $actor->can('bk.view') && ($s === null || AksesUnit::boleh($actor, $s->unit_id));
        }

        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'santri_id'));

        if ($santri === null || ! AksesUnit::boleh($actor, $santri->unit_id)) {
            return $santri === null && $actor->can('tahfidz.cetak');
        }

        // Pemegang `tahfidz.cetak`, atau pembimbing halaqah santri itu.
        $anggota = AksesPembinaan::santriHalaqah($actor);

        return $actor->can('tahfidz.cetak') || ($actor->can('tahfidz.setoran') && $anggota !== null && in_array($santri->id, $anggota, true));
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in([self::SURAT_PANGGILAN, self::RAPORT_TAHFIDZ])],
            'surat_panggilan_id' => ['required_if:jenis,'.self::SURAT_PANGGILAN, 'nullable', 'integer', 'exists:surat_panggilan,id'],
            'santri_id' => ['required_if:jenis,'.self::RAPORT_TAHFIDZ, 'nullable', 'integer', 'exists:santri,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        return ActionResult::ok(
            data: ['jenis' => $input['jenis']],
            before: [],
            after: array_filter(['jenis' => $input['jenis'], 'surat_panggilan_id' => $input['surat_panggilan_id'] ?? null, 'santri_id' => $input['santri_id'] ?? null]),
            message: 'Unduhan dicatat.',
        );
    }
}
