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
use App\Support\Surat\NomorSurat;
use Illuminate\Validation\Rule;

/**
 * Terbitkan surat keluar: nomor otomatis 001/KODE/BULAN_ROMAWI/TAHUN (berurutan per kode per tahun, dikunci) +
 * kode verifikasi QR untuk /verifikasi/{kode}. Surat terbit tidak dapat diubah. R2. Input: surat_keluar_id
 */
final class TerbitkanSuratKeluar extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terbitkan surat keluar';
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
        return ['surat_keluar_id' => ['required', 'integer', Rule::exists('surat_keluar', 'id')->where('jenis_surat', JenisSurat::Umum->value)]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = SuratKeluar::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['surat_keluar_id']);

        if ($s->status !== StatusLayanan::Draf) {
            return ActionResult::rejected('Surat ini sudah terbit atau dibatalkan.');
        }

        $nomor = NomorSurat::berikut($s->kode, $s->tanggal);
        $s->forceFill([...$nomor, 'kode_verifikasi' => NomorSurat::kodeVerifikasi(), 'status' => StatusLayanan::Terbit,
            'terbit_pada' => now(), 'diterbitkan_oleh' => $actor->userId])->save();

        return ActionResult::ok(data: ['id' => $s->id, 'nomor' => $s->nomor, 'kode_verifikasi' => $s->kode_verifikasi], subject: $s,
            before: ['status' => 'draf'], after: ['status' => 'terbit', 'nomor' => $s->nomor], message: "Surat {$s->nomor} terbit.");
    }
}
