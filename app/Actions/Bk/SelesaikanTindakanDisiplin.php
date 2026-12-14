<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TindakanSantri;
use Illuminate\Validation\ValidationException;

/**
 * Menandai tindakan disiplin (teguran lisan/tertulis) sudah dilaksanakan. R1.
 *
 * Input: id, catatan.
 */
final class SelesaikanTindakanDisiplin extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Selesaikan tindakan disiplin';
    }

    public function permission(): string
    {
        return 'bk.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, TindakanSantri::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:tindakan_disiplin,id'],
            'catatan' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tindakan = TindakanSantri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);

        if ($tindakan->status === 'selesai') {
            throw ValidationException::withMessages(['id' => 'Tindakan ini sudah selesai.']);
        }

        [$before, $after] = $this->ubahModel($tindakan, ['status' => 'selesai', 'catatan' => trim((string) $input['catatan'])]);

        return ActionResult::ok(data: ['id' => $tindakan->id], subject: $tindakan, before: $before, after: $after, message: 'Tindakan disiplin ditandai selesai.');
    }
}
