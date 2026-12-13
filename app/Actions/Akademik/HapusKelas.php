<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menghapus (soft delete) kelas yang belum pernah punya anggota maupun jadwal. R3. */
final class HapusKelas extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Hapus kelas';
    }

    public function permission(): string
    {
        return 'kelas.delete';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return ['kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->findOrFail($input['kelas_id']);

        if ($kelas->anggota()->exists() || $kelas->jadwal()->withoutGlobalScopes()->exists()) {
            throw ValidationException::withMessages(['kelas_id' => 'Kelas sudah punya riwayat anggota atau jadwal dan tidak dapat dihapus.']);
        }

        $before = $this->nilaiModel($kelas, Kelas::KOLOM);
        $kelas->mapelKelas()->withoutGlobalScopes()->delete();
        $kelas->delete();

        return ActionResult::ok(
            data: ['id' => $kelas->id],
            subject: $kelas,
            before: $before,
            after: ['deleted_at' => now()->toDateTimeString()],
            message: "Kelas {$kelas->nama} dihapus.",
        );
    }
}
