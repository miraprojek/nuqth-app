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
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menandai surat panggilan terbit telah dikirim/diserahkan ke wali (SPEC §13.6: pengiriman = R2).
 * Pengiriman WhatsApp otomatis lewat outbox menyusul di Fase 8; kini dicatat salurannya.
 *
 * Input: id, saluran (diserahkan|whatsapp|pos|email).
 */
final class KirimSuratPanggilan extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Kirim surat panggilan ke '.mb_strtolower(istilah('wali'));
    }

    public function permission(): string
    {
        return 'bk.kirim';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, SuratPanggilan::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:surat_panggilan,id,deleted_at,NULL'],
            'saluran' => ['required', Rule::in(['diserahkan', 'whatsapp', 'pos', 'email'])],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $surat = SuratPanggilan::query()->withoutGlobalScopes(['unit', 'kelas'])->with('santri')->findOrFail((int) $input['id']);

        if ($surat->status !== StatusSuratPanggilan::Terbit) {
            throw ValidationException::withMessages(['id' => 'Hanya surat berstatus terbit yang bisa dikirim.']);
        }

        [$before, $after] = $this->ubahModel($surat, ['status' => StatusSuratPanggilan::Terkirim, 'dikirim_pada' => now()]);

        return ActionResult::ok(
            data: ['id' => $surat->id, 'status' => $surat->status->value],
            subject: $surat,
            before: $before,
            after: [...$after, 'saluran' => $input['saluran']],
            message: "Surat {$surat->nomor} ditandai terkirim ke ".mb_strtolower(istilah('wali'))." {$surat->santri->nama}.",
        );
    }
}
