<?php

namespace App\Actions\Verifikasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumenVerifikasi;
use App\Models\DokumenVerifikasi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Cabut kode verifikasi dokumen (mis. salah cetak). Halaman publik lalu menampilkan "DICABUT" tanpa alasan internal. R2. */
final class CabutVerifikasiDokumen extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Cabut kode verifikasi dokumen';
    }

    public function permission(): string
    {
        return 'verifikasi_dokumen.cabut';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, DokumenVerifikasi::class, self::id($input, 'dokumen_verifikasi_id'));
    }

    public function rules(array $input): array
    {
        return [
            'dokumen_verifikasi_id' => ['required', 'integer', Rule::exists('dokumen_verifikasi', 'id')->whereNull('deleted_at')],
            'alasan' => ['required', 'string', 'min:10', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $dok = DokumenVerifikasi::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($input['dokumen_verifikasi_id']);

        // Status QR surat resmi mengikuti suratnya (D-226).
        if ($dok->subjek_type === 'surat') {
            throw ValidationException::withMessages(['dokumen_verifikasi_id' => 'Kode ini milik surat resmi. Cabut suratnya di menu Surat Resmi.']);
        }

        if ($dok->status === StatusDokumenVerifikasi::Dicabut) {
            throw ValidationException::withMessages(['dokumen_verifikasi_id' => 'Kode verifikasi ini sudah dicabut.']);
        }

        $sebelum = $dok->status->value;
        $dok->fill([
            'status' => StatusDokumenVerifikasi::Dicabut,
            'alasan_cabut' => $input['alasan'],
            'dicabut_at' => now(),
            'dicabut_oleh' => $actor->userId,
        ])->save();

        return ActionResult::ok(
            data: ['kode' => $dok->kode],
            subject: $dok,
            before: ['status' => $sebelum],
            after: ['status' => StatusDokumenVerifikasi::Dicabut->value, 'alasan' => $input['alasan']],
            message: "Kode verifikasi {$dok->kode} dicabut.",
        );
    }
}
