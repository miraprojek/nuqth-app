<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Queries\BentrokJadwal;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah jam pelajaran. Unit & profil tetap. Bila waktunya bergeser, semua jadwal yang
 * memakai jam ini diperiksa ulang agar tidak menimbulkan bentrok baru. R2.
 */
final class UbahJamPelajaran extends Action
{
    use AturanJamPelajaran, CakupanUnit, MengubahModel;

    public function __construct(private readonly BentrokJadwal $bentrok) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah jam pelajaran';
    }

    public function permission(): string
    {
        return 'jadwal.update';
    }

    public function prepare(array $input): array
    {
        $input = $this->normalkanJam($input);
        $id = self::id($input, 'jam_pelajaran_id');
        $jam = $id === null ? null : JamPelajaran::query()->withoutGlobalScopes()->find($id);

        if ($jam !== null) {
            $input['unit_id'] = $jam->unit_id;
            $input['profil'] = $jam->profil->value;
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, JamPelajaran::class, self::id($input, 'jam_pelajaran_id'));
    }

    public function rules(array $input): array
    {
        $profil = isset($input['profil']) && is_string($input['profil']) ? $input['profil'] : null;

        return [
            'jam_pelajaran_id' => ['required', 'integer', Rule::exists('jam_pelajaran', 'id')->whereNull('deleted_at')],
            ...$this->aturanJam(self::id($input, 'unit_id'), $profil, self::id($input, 'jam_pelajaran_id')),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jam = JamPelajaran::query()->findOrFail($input['jam_pelajaran_id']);
        $this->pastikanTidakBeririsan($jam->unit_id, $jam->profil->value, (string) $input['mulai'], (string) $input['selesai'], $jam->id);

        [$before, $after] = $this->ubahModel($jam, Arr::except($input, ['jam_pelajaran_id', 'unit_id', 'profil']));

        if (array_key_exists('mulai', $after) || array_key_exists('selesai', $after)) {
            $this->periksaUlangJadwal($jam);
        }

        return ActionResult::ok(
            data: ['id' => $jam->id],
            subject: $after === [] ? null : $jam,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }

    private function periksaUlangJadwal(JamPelajaran $jam): void
    {
        $jadwal = Jadwal::query()->withoutGlobalScopes()->with(['kelas', 'mapelKelas'])->where('jam_pelajaran_id', $jam->id)->get();

        foreach ($jadwal as $item) {
            $temuan = $this->bentrok->cari($item->kelas, $item->hari->value, $jam, $item->mapelKelas->pegawai_id, $item->ruang_id, $item->id);

            if ($temuan !== []) {
                throw ValidationException::withMessages(['mulai' => 'Perubahan waktu menimbulkan bentrok: '.$temuan[0]['pesan']]);
            }
        }
    }
}
