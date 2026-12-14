<?php

namespace App\Actions\Uks;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use App\Models\UksPemeriksaan;
use App\Support\Pembinaan\AksesPembinaan;
use App\Support\Pembinaan\Imt;
use Illuminate\Validation\Rule;

/**
 * Mencatat pemeriksaan kesehatan berkala: tinggi/berat → IMT & kategori, gigi, mata (SPEC §6.7). R1.
 *
 * Input: santri_id, tanggal, tinggi_cm?, berat_kg?, gigi?, mata?, visus?, catatan_medis?.
 */
final class CatatPemeriksaanUks extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat pemeriksaan kesehatan';
    }

    public function permission(): string
    {
        return 'uks.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesPembinaan::santri($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'tinggi_cm' => ['nullable', 'numeric', 'between:80,220'],
            'berat_kg' => ['nullable', 'numeric', 'between:15,200'],
            'gigi' => ['nullable', Rule::in(['baik', 'perlu_perawatan'])],
            'mata' => ['nullable', Rule::in(['normal', 'perlu_rujukan'])],
            'visus' => ['nullable', 'string', 'max:30'],
            'catatan_medis' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $tinggi = isset($input['tinggi_cm']) ? (float) $input['tinggi_cm'] : null;
        $berat = isset($input['berat_kg']) ? (float) $input['berat_kg'] : null;
        $imt = Imt::hitung($tinggi, $berat);
        $kategori = Imt::kategori($imt);

        $p = UksPemeriksaan::query()->create([
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'tanggal' => $input['tanggal'],
            'tinggi_cm' => $tinggi,
            'berat_kg' => $berat,
            'imt' => $imt,
            'kategori_imt' => $kategori,
            'gigi' => $input['gigi'] ?? null,
            'mata' => $input['mata'] ?? null,
            'visus' => ($input['visus'] ?? null) ?: null,
            'catatan' => ($input['catatan_medis'] ?? null) ?: null,
            'petugas_id' => $actor->userId,
        ]);

        $perhatian = array_filter([
            in_array($kategori, ['sangat_kurus', 'obesitas'], true) ? 'IMT '.Imt::label($kategori).' — perlu tindak lanjut gizi.' : null,
            ($input['gigi'] ?? null) === 'perlu_perawatan' ? 'Gigi perlu perawatan.' : null,
            ($input['mata'] ?? null) === 'perlu_rujukan' ? 'Mata perlu rujukan.' : null,
        ]);

        return ActionResult::ok(
            data: ['id' => $p->id, 'imt' => $imt, 'kategori_imt' => $kategori],
            subject: $p,
            before: [],
            after: ['santri_id' => $santri->id, 'tanggal' => $input['tanggal'], 'imt' => $imt, 'kategori_imt' => $kategori, 'gigi' => $p->gigi, 'mata' => $p->mata],
            warnings: array_values($perhatian),
            message: "Pemeriksaan {$santri->nama} tercatat".($imt !== null ? " (IMT {$imt})" : '').'.',
        );
    }
}
