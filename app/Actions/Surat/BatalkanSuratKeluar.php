<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSurat;
use App\Enums\StatusLayanan;
use App\Models\SuratKeluar;
use Illuminate\Validation\Rule;

/**
 * Batalkan surat keluar. Nomor tidak dipakai ulang (urutan tetap utuh untuk arsip); verifikasi QR menampilkan
 * "dibatalkan". R2. Input: surat_keluar_id, alasan
 */
final class BatalkanSuratKeluar extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Batalkan surat keluar';
    }

    public function permission(): string
    {
        return 'surat.keluar';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, SuratKeluar::class, self::id($input, 'surat_keluar_id'));
    }

    public function rules(array $input): array
    {
        return ['surat_keluar_id' => ['required', 'integer', Rule::exists('surat_keluar', 'id')->where('jenis_surat', JenisSurat::Umum->value)], 'alasan' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = SuratKeluar::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['surat_keluar_id']);

        if ($s->status === StatusLayanan::Dibatalkan) {
            return ActionResult::rejected('Surat sudah dibatalkan.');
        }

        $sebelum = $s->status->value;
        $s->forceFill(['status' => StatusLayanan::Dibatalkan, 'dibatalkan_pada' => now(), 'alasan_batal' => $input['alasan']])->save();

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: ['status' => $sebelum], after: ['status' => 'dibatalkan', 'alasan' => $input['alasan']],
            message: 'Surat dibatalkan.');
    }
}
