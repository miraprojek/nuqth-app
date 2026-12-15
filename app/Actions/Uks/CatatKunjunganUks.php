<?php

namespace App\Actions\Uks;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KondisiPulangUks;
use App\Models\Santri;
use App\Models\UksKunjungan;
use App\Support\Notifikasi\Peristiwa;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Mencatat kunjungan UKS/Poskestren (SPEC §6.7). Rincian kesehatan dienkripsi & tidak masuk audit
 * (kunci input `keluhan`, `tindakan_medis`, `obat`, `catatan_medis` disembunyikan Masker). Kondisi
 * "dijemput wali" / "dirujuk RS" menandai prioritas (notifikasi wali berprioritas tinggi — menembus jam tenang, Fase 8). R1.
 *
 * Input: santri_id, waktu_datang?, keluhan, suhu?, tindakan_medis?, obat?, kondisi_pulang?, rujukan_ke?, catatan_medis?.
 */
final class CatatKunjunganUks extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat kunjungan UKS';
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
            'waktu_datang' => ['nullable', 'date', 'before_or_equal:now'],
            'keluhan' => ['required', 'string', 'min:2', 'max:1000'],
            'suhu' => ['nullable', 'numeric', 'between:30,45'],
            'tindakan_medis' => ['nullable', 'string', 'max:1000'],
            'obat' => ['nullable', 'string', 'max:500'],
            'kondisi_pulang' => ['nullable', Rule::enum(KondisiPulangUks::class)],
            'rujukan_ke' => ['nullable', 'required_if:kondisi_pulang,dirujuk_rs', 'string', 'max:150'],
            'catatan_medis' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $kondisi = isset($input['kondisi_pulang']) ? KondisiPulangUks::from((string) $input['kondisi_pulang']) : null;

        $kunjungan = UksKunjungan::query()->create([
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'waktu_datang' => isset($input['waktu_datang']) ? Carbon::parse((string) $input['waktu_datang']) : now(),
            'keluhan' => (string) $input['keluhan'],
            'suhu' => $input['suhu'] ?? null,
            'tindakan' => ($input['tindakan_medis'] ?? null) ?: null,
            'obat' => ($input['obat'] ?? null) ?: null,
            'kondisi_pulang' => $kondisi,
            'prioritas' => $kondisi?->prioritas() ?? false,
            'rujukan_ke' => ($input['rujukan_ke'] ?? null) ?: null,
            'waktu_selesai' => $kondisi === null ? null : now(),
            'catatan' => ($input['catatan_medis'] ?? null) ?: null,
            'petugas_id' => $actor->userId,
        ]);

        Peristiwa::uks($kunjungan);

        return ActionResult::ok(
            data: ['id' => $kunjungan->id, 'prioritas' => $kunjungan->prioritas],
            subject: $kunjungan,
            before: [],
            after: ['santri_id' => $santri->id, 'kondisi_pulang' => $kondisi?->value, 'prioritas' => $kunjungan->prioritas, 'suhu' => $kunjungan->suhu],
            warnings: $kunjungan->prioritas ? ['PRIORITAS: segera hubungi '.mb_strtolower(istilah('wali'))." {$santri->nama} ({$kondisi?->getLabel()})."] : [],
            message: "Kunjungan UKS {$santri->nama} tercatat.",
        );
    }
}
