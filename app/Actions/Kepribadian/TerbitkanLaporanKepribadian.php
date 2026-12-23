<?php

namespace App\Actions\Kepribadian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\Semester;
use App\Enums\StatusLaporanKepribadian;
use App\Models\Kelas;
use App\Models\LaporanKepribadian;
use App\Queries\Kepribadian\DataLaporanKepribadian;
use App\Support\Kepribadian\AksesKepribadian;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menerbitkan laporan satu santri atau satu kelas: isi dibekukan di `data`, QR `KPR.` terbit, dan wali dapat mengunduhnya (D-203). R2.
 *
 * Input: kelas_id, semester, santri_id? (kosong = semua draf kelas ini yang catatan wali kelasnya sudah diisi).
 */
final class TerbitkanLaporanKepribadian extends Action
{
    public function __construct(private readonly DataLaporanKepribadian $data, private readonly VerifikasiDokumenService $verifikasi) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terbitkan laporan kepribadian';
    }

    public function permission(): string
    {
        return 'kepribadian.terbit';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->find(self::id($input, 'kelas_id'));

        return parent::authorize($actor, $input) && ($kelas === null || AksesKepribadian::seluruhKelas($actor, $kelas));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'semester' => ['required', Rule::enum(Semester::class)],
            'santri_id' => ['nullable', 'integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($input['kelas_id']);
        $draf = LaporanKepribadian::query()->withoutGlobalScope('unit')->with('santri')->where('kelas_id', $kelas->id)->where('semester', $input['semester'])->where('status', StatusLaporanKepribadian::Draf->value)
            ->when($input['santri_id'] ?? null, fn ($q, $id) => $q->where('santri_id', $id))->lockForUpdate()->get();
        [$siap, $kurang] = $draf->partition(fn (LaporanKepribadian $l): bool => filled($l->catatan_wali_kelas));

        if ($siap->isEmpty()) {
            throw ValidationException::withMessages(['santri_id' => $kurang->isEmpty() ? 'Tidak ada laporan draf untuk diterbitkan.' : 'Isi catatan wali kelas sebelum menerbitkan laporan.']);
        }

        $kode = $siap->map(fn (LaporanKepribadian $l): string => $this->terbitkan($l, $kelas, $actor->userId))->values()->all();

        return ActionResult::ok(
            data: ['jumlah' => count($kode), 'kode' => $kode, 'dilewati' => $kurang->count()], subject: $siap->count() === 1 ? $siap->first() : $kelas,
            before: ['status' => StatusLaporanKepribadian::Draf->value], after: ['status' => StatusLaporanKepribadian::Terbit->value, 'laporan_ids' => $siap->pluck('id')->all()],
            warnings: $kurang->isEmpty() ? [] : [count($kode).' laporan terbit. '.$kurang->count().' dilewati karena catatan wali kelas belum diisi.'],
            message: count($kode).' laporan kepribadian terbit.',
        );
    }

    private function terbitkan(LaporanKepribadian $l, Kelas $kelas, ?int $userId): string
    {
        $s = $l->santri;
        $data = $this->data->untuk($s, $kelas, $l->semester, $l);
        $dok = $this->verifikasi->terbitkan([
            'jenis' => JenisDokumenVerifikasi::LaporanKepribadian, 'unit_id' => $kelas->unit_id, 'subjek_type' => 'santri', 'subjek_id' => $s->id,
            'periode_label' => "{$kelas->tahunAjaran->nama} {$l->semester->getLabel()} · {$kelas->unit->kode}", 'tahun_semester' => substr($kelas->tahunAjaran->nama, 0, 4).'-'.$l->semester->value, 'final' => true,
            'payload' => ['laporan' => $l->id, 'isi' => hash('sha256', (string) json_encode($data))],
            'metadata' => ['lembaga' => $kelas->unit->nama, 'pemilik' => VerifikasiDokumenService::samarkanNama($s->nama), 'nis' => VerifikasiDokumenService::samarkanNis($s->nis), 'cakupan' => 'Laporan Kepribadian', 'kelas' => $kelas->nama],
        ], $userId);
        $l->update(['status' => StatusLaporanKepribadian::Terbit, 'data' => $data, 'diterbitkan_at' => now(), 'diterbitkan_oleh' => $userId, 'dokumen_verifikasi_id' => $dok->id]);

        return $dok->kode;
    }
}
