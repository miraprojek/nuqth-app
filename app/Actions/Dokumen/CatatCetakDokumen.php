<?php

namespace App\Actions\Dokumen;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\IzinSantri;
use App\Models\MutasiSantri;
use App\Models\Santri;
use Illuminate\Validation\Rule;

/**
 * Mencatat pencetakan dokumen berisi data pribadi santri (kartu, buku induk, surat mutasi)
 * agar jejak akses ada di audit log. Dokumen dibuat di luar Action (hanya baca). R1.
 */
final class CatatCetakDokumen extends Action
{
    public const KARTU = 'kartu_santri';

    public const BUKU_INDUK = 'buku_induk';

    public const SURAT_MUTASI = 'surat_mutasi';

    /** Surat izin keluar/pulang santri (Fase 3A). */
    public const SURAT_IZIN = 'surat_izin';

    public const MAKS_SANTRI = 600;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak dokumen '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'santri.cetak';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        $jenis = $input['jenis'] ?? null;

        if ($jenis === self::SURAT_IZIN) {
            $izinId = self::id($input, 'izin_id');

            return $actor->can('izin_santri.view')
                && ($izinId === null || IzinSantri::query()->whereKey($izinId)->exists());
        }

        if ($jenis === self::SURAT_MUTASI) {
            $mutasiId = self::id($input, 'mutasi_id');

            return $actor->can('mutasi.view')
                && ($mutasiId === null || MutasiSantri::query()->whereKey($mutasiId)
                    ->whereHas('santri', fn ($q) => $q->withTrashed())->exists());
        }

        if (! $actor->can('santri.cetak')) {
            return false;
        }

        // Semua santri harus terlihat oleh pengguna (cakupan unit & kelas).
        $ids = array_values(array_unique(array_filter(
            is_array($input['santri_ids'] ?? null) ? $input['santri_ids'] : [],
            'is_numeric',
        )));

        return $ids === [] || Santri::query()->whereKey($ids)->count() === count($ids);
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in([self::KARTU, self::BUKU_INDUK, self::SURAT_MUTASI, self::SURAT_IZIN])],
            'santri_ids' => ['exclude_if:jenis,'.self::SURAT_IZIN, 'required_unless:jenis,'.self::SURAT_MUTASI, 'array', 'max:'.self::MAKS_SANTRI],
            'santri_ids.*' => ['integer', 'distinct'],
            'mutasi_id' => ['required_if:jenis,'.self::SURAT_MUTASI, 'nullable', 'integer', Rule::exists('mutasi_santri', 'id')->whereNull('deleted_at')],
            'izin_id' => ['required_if:jenis,'.self::SURAT_IZIN, 'nullable', 'integer', Rule::exists('izin_santri', 'id')->whereNull('deleted_at')->whereNotNull('nomor')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = (string) $input['jenis'];

        if ($jenis === self::SURAT_IZIN) {
            $izin = IzinSantri::query()->findOrFail($input['izin_id']);

            return ActionResult::ok(
                data: ['jenis' => $jenis, 'izin_id' => $izin->id],
                subject: $izin,
                before: [],
                after: ['jenis' => $jenis, 'nomor' => $izin->nomor, 'santri_id' => $izin->santri_id],
                message: 'Surat izin dicetak.',
            );
        }

        if ($jenis === self::SURAT_MUTASI) {
            $mutasi = MutasiSantri::query()->findOrFail($input['mutasi_id']);

            return ActionResult::ok(
                data: ['jenis' => $jenis, 'mutasi_id' => $mutasi->id],
                subject: $mutasi,
                before: [],
                after: ['jenis' => $jenis, 'nomor_surat' => $mutasi->nomor_surat, 'santri_id' => $mutasi->santri_id],
                message: 'Surat mutasi dicetak.',
            );
        }

        /** @var list<int> $ids */
        $ids = array_map('intval', $input['santri_ids']);
        $subjek = count($ids) === 1 ? Santri::query()->find($ids[0]) : null;

        return ActionResult::ok(
            data: ['jenis' => $jenis, 'santri_ids' => $ids],
            subject: $subjek,
            before: [],
            after: ['jenis' => $jenis, 'jumlah' => count($ids), 'santri_ids' => $ids],
            message: $jenis === self::KARTU ? count($ids).' kartu dicetak.' : 'Buku induk dicetak.',
        );
    }
}
