<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSuratPanggilan;
use App\Models\SuratPanggilan;
use Illuminate\Validation\ValidationException;

/**
 * Membatalkan surat panggilan (salah terbit/poin dibatalkan). Nomor tetap tercatat; tidak dihapus. R2.
 *
 * Input: id, alasan.
 */
final class BatalkanSuratPanggilan extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Batalkan surat panggilan';
    }

    public function permission(): string
    {
        return 'bk.surat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, SuratPanggilan::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:surat_panggilan,id,deleted_at,NULL'],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $surat = SuratPanggilan::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);

        if (in_array($surat->status, [StatusSuratPanggilan::Selesai, StatusSuratPanggilan::Batal], true)) {
            throw ValidationException::withMessages(['id' => 'Surat yang sudah selesai/batal tidak bisa dibatalkan.']);
        }

        [$before, $after] = $this->ubahModel($surat, ['status' => StatusSuratPanggilan::Batal, 'alasan_batal' => trim((string) $input['alasan'])]);

        return ActionResult::ok(
            data: ['id' => $surat->id],
            subject: $surat,
            before: $before,
            after: $after,
            message: 'Surat panggilan dibatalkan.',
        );
    }
}
