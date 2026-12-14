<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKasus;
use App\Models\KasusBk;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Memperbarui status kasus BK: ditangani, dirujuk (wajib tujuan rujukan), atau selesai. R1.
 *
 * Input: id, status, rujukan_ke?, ringkasan?.
 */
final class UbahStatusKasus extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah status kasus BK';
    }

    public function permission(): string
    {
        return 'bk.kasus';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, KasusBk::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:kasus_bk,id,deleted_at,NULL'],
            'status' => ['required', Rule::enum(StatusKasus::class)],
            'rujukan_ke' => ['nullable', 'required_if:status,dirujuk', 'string', 'max:150'],
            'ringkasan' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kasus = KasusBk::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);

        if ($kasus->status === StatusKasus::Selesai && $input['status'] !== StatusKasus::Selesai->value) {
            throw ValidationException::withMessages(['status' => 'Kasus yang sudah selesai tidak dibuka ulang; buat kasus baru.']);
        }

        $status = StatusKasus::from((string) $input['status']);
        $data = [
            'status' => $status,
            'tanggal_tutup' => $status === StatusKasus::Selesai ? today() : null,
            ...(array_key_exists('rujukan_ke', $input) ? ['rujukan_ke' => $input['rujukan_ke'] ?: null] : []),
            ...(array_key_exists('ringkasan', $input) && $input['ringkasan'] !== null ? ['ringkasan' => $input['ringkasan']] : []),
        ];

        [$before, $after] = $this->ubahModel($kasus, $data);

        return ActionResult::ok(
            data: ['id' => $kasus->id, 'status' => $kasus->status->value],
            subject: $kasus,
            before: $before,
            after: $after,
            message: "Status kasus menjadi {$kasus->status->getLabel()}.",
        );
    }
}
