<?php

namespace App\Actions\Uks;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KondisiPulangUks;
use App\Models\UksKunjungan;
use App\Support\Notifikasi\Peristiwa;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menutup kunjungan UKS dengan tindakan, obat, dan kondisi pulang (prioritas otomatis). R1.
 *
 * Input: id, kondisi_pulang, tindakan_medis?, obat?, rujukan_ke?, catatan_medis?.
 */
final class SelesaikanKunjunganUks extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Selesaikan kunjungan UKS';
    }

    public function permission(): string
    {
        return 'uks.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, UksKunjungan::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:uks_kunjungan,id,deleted_at,NULL'],
            'kondisi_pulang' => ['required', Rule::enum(KondisiPulangUks::class)],
            'tindakan_medis' => ['nullable', 'string', 'max:1000'],
            'obat' => ['nullable', 'string', 'max:500'],
            'rujukan_ke' => ['nullable', 'required_if:kondisi_pulang,dirujuk_rs', 'string', 'max:150'],
            'catatan_medis' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $k = UksKunjungan::query()->withoutGlobalScopes(['unit', 'kelas'])->with('santri')->findOrFail((int) $input['id']);

        if ($k->selesai()) {
            throw ValidationException::withMessages(['id' => 'Kunjungan ini sudah selesai.']);
        }

        $kondisi = KondisiPulangUks::from((string) $input['kondisi_pulang']);
        $k->fill([
            'kondisi_pulang' => $kondisi,
            'prioritas' => $kondisi->prioritas(),
            'waktu_selesai' => now(),
            'rujukan_ke' => ($input['rujukan_ke'] ?? null) ?: $k->rujukan_ke,
            ...(($input['tindakan_medis'] ?? null) ? ['tindakan' => $input['tindakan_medis']] : []),
            ...(($input['obat'] ?? null) ? ['obat' => $input['obat']] : []),
            ...(($input['catatan_medis'] ?? null) ? ['catatan' => $input['catatan_medis']] : []),
        ])->save();

        Peristiwa::uks($k);

        return ActionResult::ok(
            data: ['id' => $k->id, 'prioritas' => $k->prioritas],
            subject: $k,
            before: ['kondisi_pulang' => null],
            after: ['kondisi_pulang' => $kondisi->value, 'prioritas' => $k->prioritas],
            warnings: $k->prioritas ? ['PRIORITAS: segera hubungi '.mb_strtolower(istilah('wali'))." {$k->santri->nama} ({$kondisi->getLabel()})."] : [],
            message: "Kunjungan {$k->santri->nama} selesai: {$kondisi->getLabel()}.",
        );
    }
}
