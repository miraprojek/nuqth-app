<?php

namespace App\Actions\Santri;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use App\Models\Wali;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Menambah wali santri, opsional langsung dihubungkan ke seorang santri (SPEC §7.2). R2. */
final class BuatWali extends Action
{
    use AturanWali, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah '.mb_strtolower(istilah('wali'));
    }

    public function permission(): string
    {
        return 'wali.create';
    }

    public function prepare(array $input): array
    {
        return $this->normalkanWali($input);
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehNikWali($actor, $input)
            && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            ...$this->aturanWali(null),
            'santri_id' => ['nullable', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'is_utama' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $wali = Wali::query()->create(Arr::except($input, ['santri_id', 'is_utama']));
        $after = $this->nilaiModel($wali, Wali::KOLOM);

        if (($input['nik'] ?? null) !== null) {
            $after['nik'] = 'diisi';
        }

        if (isset($input['santri_id'])) {
            $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);
            $adaUtama = $santri->wali()->withoutGlobalScopes()->wherePivot('is_utama', true)->exists();
            $utama = (bool) ($input['is_utama'] ?? ! $adaUtama);

            if ($utama) {
                $santri->wali()->newPivotQuery()->update(['is_utama' => false]);
            }

            $santri->wali()->attach($wali->id, ['hubungan' => $wali->hubungan->value, 'is_utama' => $utama, 'boleh_terima_notif' => true]);
            $after['santri_id'] = $santri->id;
        }

        return ActionResult::ok(
            data: ['id' => $wali->id],
            subject: $wali,
            before: [],
            after: $after,
            message: istilah('wali')." {$wali->nama} ditambahkan.",
        );
    }
}
