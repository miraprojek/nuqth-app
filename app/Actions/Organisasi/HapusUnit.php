<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Unit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menghapus (soft delete) unit pendidikan. Ditolak bila masih punya tahun ajaran aktif. R3.
 */
final class HapusUnit extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Hapus unit pendidikan';
    }

    public function permission(): string
    {
        return 'unit.delete';
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unit = Unit::query()->findOrFail($input['unit_id']);

        if ($unit->tahunAjaran()->where('is_aktif', true)->exists()) {
            throw ValidationException::withMessages([
                'unit_id' => 'Unit masih memiliki tahun ajaran aktif. Tutup tahun ajaran lebih dulu.',
            ]);
        }

        $before = $this->nilaiModel($unit, Unit::KOLOM);
        $unit->delete();

        return ActionResult::ok(
            data: ['id' => $unit->id],
            subject: $unit,
            before: $before,
            after: ['deleted_at' => now()->toDateTimeString()],
            message: "Unit {$unit->nama} dihapus.",
        );
    }
}
