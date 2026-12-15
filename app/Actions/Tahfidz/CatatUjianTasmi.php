<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use App\Models\TahfidzCapaian;
use App\Models\TasmiUjian;
use App\Support\AksesUnit;
use App\Support\Tahfidz\HitungTahfidz;
use App\Support\Tahfidz\Mushaf;

/**
 * Mencatat ujian tasmi' per juz (SPEC §6.7): nilai kelancaran, tajwid, fashahah → nilai akhir, predikat,
 * lulus. Bila hafalan juz itu belum 100% di capaian, diberi peringatan (tidak ditolak). R1.
 *
 * Input: santri_id, juz, tanggal, nilai_kelancaran, nilai_tajwid, nilai_fashahah, catatan?.
 */
final class CatatUjianTasmi extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return "Catat ujian tasmi'";
    }

    public function permission(): string
    {
        return 'tahfidz.tasmi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'santri_id'));

        return $santri === null || AksesUnit::boleh($actor, $santri->unit_id);
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'juz' => ['required', 'integer', 'between:1,30'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'nilai_kelancaran' => ['required', 'integer', 'between:0,100'],
            'nilai_tajwid' => ['required', 'integer', 'between:0,100'],
            'nilai_fashahah' => ['required', 'integer', 'between:0,100'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $juz = (int) $input['juz'];
        $nilai = HitungTahfidz::rata((int) $input['nilai_kelancaran'], (int) $input['nilai_tajwid'], (int) $input['nilai_fashahah']);

        $ujian = TasmiUjian::query()->create([
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'juz' => $juz,
            'tanggal' => $input['tanggal'],
            'penguji_id' => $actor->userId,
            'nilai_kelancaran' => (int) $input['nilai_kelancaran'],
            'nilai_tajwid' => (int) $input['nilai_tajwid'],
            'nilai_fashahah' => (int) $input['nilai_fashahah'],
            'nilai_akhir' => $nilai,
            'predikat' => HitungTahfidz::predikat($nilai),
            'lulus' => HitungTahfidz::lulus($nilai),
            'catatan' => ($input['catatan'] ?? null) ?: null,
        ]);

        $capaian = TahfidzCapaian::query()->where('santri_id', $santri->id)->first();
        $hafal = $capaian?->per_juz[$juz - 1] ?? 0;
        $peringatan = $hafal < Mushaf::ayatDalamJuz($juz)
            ? ["Catatan setoran juz {$juz} baru ".HitungTahfidz::persenJuz($juz, $hafal).'% — periksa kelengkapan setoran ziyadah.']
            : [];

        return ActionResult::ok(
            data: ['id' => $ujian->id, 'nilai_akhir' => $nilai, 'predikat' => $ujian->predikat, 'lulus' => $ujian->lulus],
            subject: $ujian,
            before: [],
            after: $this->nilaiModel($ujian, ['santri_id', 'juz', 'tanggal', 'nilai_akhir', 'predikat', 'lulus']),
            warnings: $peringatan,
            message: "Tasmi' juz {$juz} {$santri->nama}: {$ujian->predikat} (".number_format($nilai, 1, ',', '.').').',
        );
    }
}
