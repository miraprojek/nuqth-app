<?php

namespace App\Actions\Santri;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Wali;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Mengubah data wali santri. Wali hanya dapat diubah bila terlihat dalam cakupan unit Actor. R2. */
final class UbahWali extends Action
{
    use AturanWali, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah data '.mb_strtolower(istilah('wali'));
    }

    public function permission(): string
    {
        return 'wali.update';
    }

    public function prepare(array $input): array
    {
        $input = $this->normalkanWali($input);
        $id = self::id($input, 'wali_id');
        $wali = $id === null ? null : Wali::query()->withoutGlobalScopes()->find($id);

        // Ubah sebagian: kolom wajib yang tidak dikirim memakai nilai sekarang.
        return $wali === null ? $input : $input + ['nama' => $wali->nama, 'hubungan' => $wali->hubungan->value];
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'wali_id');

        // authorize() berjalan di dalam ActorContext: Wali::query() sudah dibatasi cakupan unit Actor.
        // Wali yang tidak ada sama sekali dibiarkan lolos agar validasi `exists` yang menolak.
        $terlihat = $id === null
            || Wali::query()->whereKey($id)->exists()
            || Wali::query()->withoutGlobalScopes()->whereKey($id)->doesntExist();

        return parent::authorize($actor, $input) && $this->bolehNikWali($actor, $input) && $terlihat;
    }

    public function rules(array $input): array
    {
        return [
            'wali_id' => ['required', 'integer', Rule::exists('wali', 'id')->whereNull('deleted_at')],
            ...$this->aturanWali(self::id($input, 'wali_id')),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $wali = Wali::query()->withoutGlobalScopes()->findOrFail($input['wali_id']);
        $nikLama = $wali->nik;

        [$before, $after] = $this->ubahModel($wali, Arr::except($input, 'wali_id'));
        unset($before['nik_hash'], $after['nik_hash']);

        if (array_key_exists('nik', $after)) {
            $before['nik'] = $nikLama === null ? null : 'diisi';
            $after['nik'] = $wali->nik === null ? null : 'diisi (baru)';
        }

        return ActionResult::ok(
            data: ['id' => $wali->id],
            subject: $after === [] ? null : $wali,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
