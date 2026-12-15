<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Models\TahunAjaran;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/**
 * Membuka tahun ajaran baru untuk satu unit (belum aktif). SPEC §6.1. R2.
 */
final class BuatTahunAjaran extends Action
{
    use AturanTahunAjaran, MengubahModel;

    private const KOLOM = ['unit_id', 'nama', 'mulai', 'selesai', 'semester_aktif', 'is_aktif'];

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah tahun ajaran';
    }

    public function permission(): string
    {
        return 'tahun_ajaran.create';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $unitId = is_numeric($input['unit_id'] ?? null) ? (int) $input['unit_id'] : null;

        return parent::authorize($actor, $input) && AksesUnit::boleh($actor, $unitId);
    }

    public function rules(array $input): array
    {
        $unitId = is_numeric($input['unit_id'] ?? null) ? (int) $input['unit_id'] : null;

        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            ...$this->aturanTahunAjaran($unitId, null, true),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ta = TahunAjaran::query()->create([
            ...$input,
            'semester_aktif' => $input['semester_aktif'] ?? Semester::Ganjil->value,
            'is_aktif' => false,
        ]);

        return ActionResult::ok(
            data: ['id' => $ta->id],
            subject: $ta,
            before: [],
            after: $this->nilaiModel($ta, self::KOLOM),
            message: "Tahun ajaran {$ta->nama} dibuat. Aktifkan bila sudah siap dipakai.",
        );
    }
}
