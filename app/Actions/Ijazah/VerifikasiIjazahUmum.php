<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\JenisIjazah;
use App\Enums\TipeRombel;
use App\Models\Ijazah;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mencocokkan arsip ijazah umum dengan dokumen asli lalu mendaftarkan kode IJZ. (Tahap 12D-2). R2. */
final class VerifikasiIjazahUmum extends Action
{
    use CakupanUnit;

    public function __construct(private readonly VerifikasiDokumenService $layanan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Verifikasi ijazah umum';
    }

    public function permission(): string
    {
        return 'ijazah.arsip';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Ijazah::class, self::id($input, 'ijazah_id'));
    }

    public function rules(array $input): array
    {
        return [
            'ijazah_id' => ['required', 'integer', Rule::exists('ijazah', 'id')->where('jenis', JenisIjazah::Umum->value)->whereNull('deleted_at')],
            'serial_no' => ['required', 'string', 'max:80', Rule::unique('ijazah', 'serial_no')->ignore(self::id($input, 'ijazah_id'))],
            'nomor_skl' => ['nullable', 'string', 'max:80'],
            'tanggal_lulus' => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $i = Ijazah::query()->withoutGlobalScopes()->with(['santri', 'alumni', 'unit'])->lockForUpdate()->findOrFail((int) $input['ijazah_id']);

        if ($i->diverifikasi_pada !== null) {
            throw ValidationException::withMessages(['ijazah_id' => 'Ijazah ini sudah diverifikasi.']);
        }

        $sebelum = ['serial_no' => $i->serial_no, 'tanggal_lulus' => $i->tanggal_lulus->toDateString()];
        $i->fill(['serial_no' => $input['serial_no'], 'nomor_skl' => $input['nomor_skl'] ?? $i->nomor_skl, 'tanggal_lulus' => $input['tanggal_lulus']]);
        $pemilik = $i->santri ?? $i->alumni;
        $dok = $this->layanan->terbitkan([
            'jenis' => JenisDokumenVerifikasi::Ijazah, 'jalur' => TipeRombel::Formal, 'unit_id' => $i->unit_id,
            'subjek_type' => $i->santri_id !== null ? 'santri' : 'alumni', 'subjek_id' => (int) ($i->santri_id ?? $i->alumni_id),
            'periode_label' => "Ijazah Umum {$i->unit->kode}", 'tahun_semester' => ($i->tanggal_lulus->year - 1).'-2', 'nomor_dokumen' => $i->serial_no, 'final' => true,
            'payload' => ['serial' => $i->serial_no, 'skl' => $i->nomor_skl, 'lulus' => $i->tanggal_lulus->toDateString(), 'sha256' => $i->berkas?->sha256],
            'metadata' => ['lembaga' => $i->unit->nama, 'pemilik' => VerifikasiDokumenService::samarkanNama((string) $pemilik?->nama), 'cakupan' => 'Lulus tahun '.$i->tanggal_lulus->year],
        ], $actor->userId);
        $i->fill(['diverifikasi_oleh' => $actor->userId, 'diverifikasi_pada' => now(), 'dokumen_verifikasi_id' => $dok->id])->save();

        return ActionResult::ok(data: ['ijazah_id' => $i->id, 'kode' => $dok->kode], subject: $i, before: $sebelum,
            after: ['serial_no' => $i->serial_no, 'tanggal_lulus' => $i->tanggal_lulus->toDateString(), 'kode' => $dok->kode], message: "Ijazah umum terverifikasi ({$dok->kode}).");
    }
}
