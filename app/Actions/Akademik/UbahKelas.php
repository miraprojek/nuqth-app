<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mengubah kelas (unit & tahun ajaran tetap). Kapasitas tidak boleh di bawah jumlah anggota aktif. R2. */
final class UbahKelas extends Action
{
    use AturanKelas, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah kelas';
    }

    public function permission(): string
    {
        return 'kelas.update';
    }

    public function prepare(array $input): array
    {
        $id = self::id($input, 'kelas_id');
        $kelas = $id === null ? null : Kelas::query()->withoutGlobalScopes()->find($id);

        if ($kelas !== null) {
            $input['unit_id'] = $kelas->unit_id;
            $input['tahun_ajaran_id'] = $kelas->tahun_ajaran_id;
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            ...$this->aturanKelas(self::id($input, 'tahun_ajaran_id'), self::id($input, 'kelas_id')),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->findOrFail($input['kelas_id']);
        $this->pastikanKelasKonsisten($input, $kelas->id);

        $anggota = $kelas->jumlahAnggotaAktif();

        if ((int) $input['kapasitas'] < $anggota) {
            throw ValidationException::withMessages(['kapasitas' => "Kapasitas tidak boleh kurang dari jumlah anggota aktif ({$anggota})."]);
        }

        [$before, $after] = $this->ubahModel($kelas, [...Arr::except($input, ['kelas_id', 'unit_id', 'tahun_ajaran_id']), ...$this->rombel($input, $kelas)]);

        return ActionResult::ok(
            data: ['id' => $kelas->id],
            subject: $after === [] ? null : $kelas,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
