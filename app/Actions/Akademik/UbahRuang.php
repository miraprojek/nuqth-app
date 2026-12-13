<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Ruang;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Mengubah data ruang. R2. */
final class UbahRuang extends Action
{
    use AturanRuang, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah ruang';
    }

    public function permission(): string
    {
        return 'ruang.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehUnitTarget($actor, Ruang::class, self::id($input, 'ruang_id'))
            && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'ruang_id' => ['required', 'integer', Rule::exists('ruang', 'id')->whereNull('deleted_at')],
            ...$this->aturanRuang(self::id($input, 'ruang_id')),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ruang = Ruang::query()->findOrFail($input['ruang_id']);
        [$before, $after] = $this->ubahModel($ruang, Arr::except($input, 'ruang_id'));

        return ActionResult::ok(
            data: ['id' => $ruang->id],
            subject: $after === [] ? null : $ruang,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
