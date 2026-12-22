<?php

namespace App\Actions\Transkrip;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\TipeRombel;
use App\Models\Santri;
use App\Models\Transkrip;
use App\Models\Unit;
use App\Queries\Transkrip\DataTranskrip;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menerbitkan transkrip nilai bernomor `0001/TR/{NPSN}/{TAHUN}` dengan kode verifikasi T. (Tahap 12D-2). R1.
 * Terbit ulang memakai nomor yang sama: isi dibekukan ulang, kode lama menjadi DIGANTI bila isinya berubah.
 */
final class TerbitkanTranskrip extends Action
{
    use CakupanUnit;

    public function __construct(
        private readonly DataTranskrip $data,
        private readonly VerifikasiDokumenService $layanan,
    ) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Terbitkan transkrip nilai';
    }

    public function permission(): string
    {
        return 'transkrip.cetak';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'jalur' => ['required', Rule::enum(TipeRombel::class)],
            'tanggal_lulus' => ['nullable', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jalur = TipeRombel::from($input['jalur']);
        $santri = Santri::query()->withoutGlobalScopes()->with('wali')->findOrFail((int) $input['santri_id']);
        // Baris unit dikunci supaya dua penerbitan bersamaan tidak mendapat nomor urut yang sama.
        $unit = Unit::query()->withoutGlobalScopes()->with('kepala')->lockForUpdate()->findOrFail((int) $input['unit_id']);
        $lulus = isset($input['tanggal_lulus']) ? Carbon::parse($input['tanggal_lulus']) : DataTranskrip::tanggalLulus($santri, $unit, $jalur);
        $isi = $this->data->untuk($santri, $unit, $jalur, $lulus);

        if ($isi === null) {
            throw ValidationException::withMessages(['santri_id' => 'Belum ada rapor final atau terbit pada jalur ini untuk dasar transkrip.']);
        }

        if ($jalur === TipeRombel::Formal && $lulus === null) {
            throw ValidationException::withMessages(['tanggal_lulus' => 'Isi tanggal lulus lebih dulu; SKL atau status lulus belum tercatat.']);
        }

        $transkrip = Transkrip::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('unit_id', $unit->id)->where('jalur', $jalur->value)->first();
        $sebelum = $transkrip === null ? [] : ['nomor' => $transkrip->nomor, 'diterbitkan_pada' => $transkrip->diterbitkan_pada?->toDateTimeString()];

        if ($transkrip === null) {
            $tahun = ($lulus ?? now())->year;
            $urut = (int) Transkrip::query()->withoutGlobalScopes()->withTrashed()->where('unit_id', $unit->id)->where('tahun', $tahun)->max('urut') + 1;
            $transkrip = new Transkrip([
                'santri_id' => $santri->id, 'unit_id' => $unit->id, 'jalur' => $jalur, 'tahun' => $tahun, 'urut' => $urut,
                'nomor' => sprintf('%04d/TR/%s/%d', $urut, $unit->npsn ?: $unit->kode, $tahun),
            ]);
        }

        $dok = $this->layanan->terbitkan([
            'jenis' => JenisDokumenVerifikasi::Transkrip,
            'jalur' => $jalur,
            'unit_id' => $unit->id,
            'subjek_type' => 'santri',
            'subjek_id' => $santri->id,
            // Mesin QR mencocokkan versi lama lewat label ini, jadi jalur & unit wajib tertulis (D-180).
            'periode_label' => $jalur === TipeRombel::PondokTmi ? 'Transkrip Pondok' : "Transkrip Formal {$unit->kode}",
            'tahun_semester' => substr($isi['tahun_ajaran'], 0, 4).'-2',
            'nomor_dokumen' => $transkrip->nomor,
            'final' => $isi['semester_terisi'] === $isi['semester_maks'],
            'payload' => ['nomor' => $transkrip->nomor, 'isi' => $isi],
            'metadata' => ['lembaga' => $unit->nama, 'pemilik' => VerifikasiDokumenService::samarkanNama($santri->nama), 'kelas' => $isi['kelas']],
        ], $actor->userId);

        $transkrip->fill([
            'program' => $isi['program'], 'tanggal_lulus' => $lulus, 'data' => $isi,
            'dokumen_verifikasi_id' => $dok->id, 'diterbitkan_pada' => now(),
        ])->save();

        return ActionResult::ok(
            data: ['transkrip_id' => $transkrip->id, 'nomor' => $transkrip->nomor, 'kode' => $dok->kode],
            subject: $transkrip,
            before: $sebelum,
            after: ['santri_id' => $santri->id, 'nomor' => $transkrip->nomor, 'kode' => $dok->kode, 'semester_terisi' => $isi['semester_terisi']],
            warnings: $isi['semester_terisi'] < $isi['semester_maks'] ? ["Transkrip memuat {$isi['semester_terisi']} dari {$isi['semester_maks']} semester."] : [],
            message: "Transkrip {$santri->nama} terbit ({$transkrip->nomor}).",
        );
    }
}
