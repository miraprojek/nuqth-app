<?php

namespace App\Actions\Kepegawaian;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pegawai;
use App\Support\Telepon;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Mengubah data pegawai beserta nama/HP akunnya. NIK & rekening butuh `pegawai.lihat_rekening`. R2. */
final class UbahPegawai extends Action
{
    use AturanPegawai, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah data pegawai';
    }

    public function permission(): string
    {
        return 'pegawai.update';
    }

    public function prepare(array $input): array
    {
        $input = $this->normalkanPegawai($input);

        if (array_key_exists('phone', $input)) {
            $input['phone'] = Telepon::untukValidasi($input['phone']);
        }

        $id = self::id($input, 'pegawai_id');
        $pegawai = $id === null ? null : Pegawai::query()->withoutGlobalScopes()->find($id);

        // Ubah sebagian: kolom wajib yang tidak dikirim memakai nilai sekarang.
        return $pegawai === null ? $input : $input + ['jenis' => $pegawai->jenis->value, 'status_kepegawaian' => $pegawai->status_kepegawaian->value];
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehUnitTarget($actor, Pegawai::class, self::id($input, 'pegawai_id'))
            && $this->bolehUnitInput($actor, $input)
            && $this->bolehKolomRahasiaPegawai($actor, $input);
    }

    public function rules(array $input): array
    {
        $id = self::id($input, 'pegawai_id');
        $userId = $id === null ? null : Pegawai::query()->withoutGlobalScopes()->whereKey($id)->value('user_id');

        return [
            'pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:'.Telepon::POLA, Rule::unique('users', 'phone')->ignore($userId)],
            ...$this->aturanPegawai($id),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawai = Pegawai::query()->withoutGlobalScopes()->with('user')->findOrFail($input['pegawai_id']);
        $adaLama = ['nik' => $pegawai->nik !== null, 'rekening' => $pegawai->rekening !== null];

        [$beforeAkun, $afterAkun] = $this->ubahModel($pegawai->user, Arr::only($input, ['name', 'phone']));
        [$before, $after] = $this->ubahModel($pegawai, Arr::except($input, ['pegawai_id', 'name', 'phone']));
        [$before, $after] = self::samarkanAuditPegawai($before, $after, $adaLama, $pegawai);

        if (array_key_exists('unit_id', $after) && $pegawai->unit_id !== null) {
            $pegawai->user->units()->syncWithoutDetaching([$pegawai->unit_id]);
        }

        $before = [...$beforeAkun, ...$before];
        $after = [...$afterAkun, ...$after];

        return ActionResult::ok(
            data: ['id' => $pegawai->id, 'changed' => array_keys($after)],
            subject: $after === [] ? null : $pegawai,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
