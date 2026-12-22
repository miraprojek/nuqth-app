<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisBerkasAlumni;
use App\Enums\JenisIjazah;
use App\Enums\StatusSkl;
use App\Models\Alumni;
use App\Models\AlumniBerkas;
use App\Models\Ijazah;
use App\Models\Santri;
use App\Models\Skl;
use App\Support\Dokumen\BerkasPrivat;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mengarsipkan scan ijazah umum (dari Dinas/Kementerian) di disk privat (Tahap 12D-2). R1. Belum ber-QR sampai diverifikasi TU. */
final class ArsipkanIjazahUmum extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Arsipkan ijazah umum';
    }

    public function permission(): string
    {
        return 'ijazah.arsip';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required_without:alumni_id', 'nullable', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'alumni_id' => ['required_without:santri_id', 'prohibits:santri_id', 'nullable', 'integer', Rule::exists('alumni', 'id')->whereNull('deleted_at')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'serial_no' => ['required', 'string', 'max:80'],
            'nomor_skl' => ['nullable', 'string', 'max:80'],
            'tanggal_lulus' => ['required', 'date', 'before_or_equal:today'],
            'berkas_path' => ['required', 'string', 'max:255'],
            'nama_asli' => ['nullable', 'string', 'max:191'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pemilik = array_filter(['santri_id' => self::id($input, 'santri_id'), 'alumni_id' => self::id($input, 'alumni_id')]);
        $nama = isset($pemilik['santri_id']) ? Santri::query()->withoutGlobalScopes()->findOrFail($pemilik['santri_id'])->nama : Alumni::query()->findOrFail($pemilik['alumni_id'])->nama;
        $ijazah = Ijazah::query()->withoutGlobalScopes()->where($pemilik)->where('unit_id', (int) $input['unit_id'])->where('jenis', JenisIjazah::Umum->value)->lockForUpdate()->first();

        if ($ijazah?->diverifikasi_pada !== null) {
            throw ValidationException::withMessages(['santri_id' => 'Ijazah umum ini sudah diverifikasi dan tidak bisa diganti.']);
        }

        if (Ijazah::query()->withoutGlobalScopes()->withTrashed()->where('serial_no', $input['serial_no'])->when($ijazah, fn ($q) => $q->whereKeyNot($ijazah->id))->exists()) {
            throw ValidationException::withMessages(['serial_no' => 'Nomor seri ini sudah dipakai ijazah lain.']);
        }

        $berkas = AlumniBerkas::query()->create([
            ...$pemilik, ...BerkasPrivat::periksa($input['berkas_path']), 'jenis' => JenisBerkasAlumni::Ijazah, 'judul' => "Ijazah umum {$input['serial_no']}",
            'nama_asli' => $input['nama_asli'] ?? basename($input['berkas_path']),
        ]);
        $ijazah?->berkas?->delete(); // soft delete: scan lama tetap tersimpan
        $skl = isset($pemilik['santri_id']) ? Skl::query()->withoutGlobalScopes()->where('santri_id', $pemilik['santri_id'])->where('unit_id', (int) $input['unit_id'])->where('status', StatusSkl::Terbit->value)->value('nomor') : null;
        $ijazah ??= new Ijazah;
        $ijazah->fill([
            ...$pemilik, 'unit_id' => (int) $input['unit_id'], 'jenis' => JenisIjazah::Umum, 'serial_no' => $input['serial_no'],
            'nomor_skl' => $input['nomor_skl'] ?? $skl, 'tanggal_lulus' => $input['tanggal_lulus'], 'alumni_berkas_id' => $berkas->id,
        ])->save();

        return ActionResult::ok(
            data: ['ijazah_id' => $ijazah->id, 'berkas_id' => $berkas->id], subject: $ijazah, before: [],
            after: ['serial_no' => $ijazah->serial_no, 'tanggal_lulus' => $input['tanggal_lulus'], 'sha256' => $berkas->sha256], message: "Scan ijazah umum {$nama} diarsipkan; menunggu verifikasi.",
        );
    }
}
