<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use App\Models\MapelKelas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Melepas mapel dari kelas (hanya bila belum ada jadwalnya). R2. */
final class LepasMapelKelas extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Lepas mapel dari kelas';
    }

    public function permission(): string
    {
        return 'kelas.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'mapel_kelas_id');
        $kelasId = $id === null ? null : MapelKelas::query()->withoutGlobalScopes()->whereKey($id)->value('kelas_id');

        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, is_numeric($kelasId) ? (int) $kelasId : null);
    }

    public function rules(array $input): array
    {
        return ['mapel_kelas_id' => ['required', 'integer', Rule::exists('mapel_kelas', 'id')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mk = MapelKelas::query()->withoutGlobalScopes()->with(['mapel', 'kelas'])->findOrFail($input['mapel_kelas_id']);

        if ($mk->jadwal()->withoutGlobalScopes()->exists()) {
            throw ValidationException::withMessages(['mapel_kelas_id' => 'Mapel ini sudah punya jadwal. Hapus jadwalnya lebih dulu.']);
        }

        $before = ['kelas_id' => $mk->kelas_id, 'mapel_id' => $mk->mapel_id, 'pegawai_id' => $mk->pegawai_id, 'jam_per_minggu' => $mk->jam_per_minggu];
        $mk->delete();

        return ActionResult::ok(
            data: ['id' => $mk->id],
            subject: $mk->kelas,
            before: $before,
            after: [],
            message: "{$mk->mapel->nama} dilepas dari kelas {$mk->kelas->nama}.",
        );
    }
}
