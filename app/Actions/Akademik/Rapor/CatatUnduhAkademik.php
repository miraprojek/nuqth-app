<?php

namespace App\Actions\Akademik\Rapor;

use App\Actions\Action;
use App\Actions\Akademik\Ujian\AksesUjian;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use App\Models\RaporCetak;
use App\Models\RencanaAjar;
use App\Models\Skl;
use App\Models\Transkrip;
use App\Models\Ujian;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesKelas;
use App\Support\Cbt\AksesHasil;
use Illuminate\Validation\Rule;

/**
 * Mencatat unduhan dokumen akademik berisi data pribadi (rapor, legger, SKL, kartu peserta ujian) serta RPP/I'dad
 * agar jejak aksesnya ada di audit log. Dokumen dibuat di luar Action (hanya baca). R1.
 */
final class CatatUnduhAkademik extends Action
{
    use AksesUjian;

    public const RAPOR = 'rapor';

    public const RAPOR_CETAK = 'rapor_cetak';

    public const LEGGER = 'legger';

    public const SKL = 'skl';

    public const KARTU_UJIAN = 'kartu_ujian';

    public const RENCANA_AJAR = 'rencana_ajar';

    public const REKAP_CBT = 'rekap_cbt';

    public const LEGER_CBT = 'leger_cbt';

    public const TRANSKRIP = 'transkrip';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unduh dokumen akademik';
    }

    /** Izin dicek per jenis dokumen di authorize(). */
    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        return match ($input['jenis'] ?? null) {
            self::RAPOR, self::LEGGER => $actor->can('rapor.cetak') && AksesNilai::bolehKelas($actor, Kelas::query()->withoutGlobalScopes()->find(self::id($input, 'kelas_id'))),
            self::RAPOR_CETAK => $actor->can('rapor.cetak') && AksesNilai::bolehKelas($actor, Kelas::query()->withoutGlobalScopes()->find(RaporCetak::query()->whereKey(self::id($input, 'rapor_cetak_id'))->value('kelas_id'))),
            self::SKL => $actor->can('skl.view') && Skl::query()->whereKey(self::id($input, 'skl_id'))->exists(),
            self::TRANSKRIP => $actor->can('transkrip.view') && Transkrip::query()->whereKey(self::id($input, 'transkrip_id'))->exists(),
            self::KARTU_UJIAN => $actor->can('ujian.view') && $this->bolehAwasiUjian($actor, Ujian::query()->find(self::id($input, 'ujian_id'))),
            self::RENCANA_AJAR => $actor->can('rencana_ajar.view') && $this->bolehRencana($actor, RencanaAjar::query()->find(self::id($input, 'rencana_ajar_id'))),
            self::REKAP_CBT => ($ujian = Ujian::query()->find(self::id($input, 'ujian_id'))) !== null && AksesHasil::boleh($actor, $ujian),
            // Leger memuat nilai semua mapel: hanya kurikulum dan wali kelas rombelnya.
            self::LEGER_CBT => $actor->can('ujian.view') && ($kelas = Kelas::query()->withoutGlobalScopes()->find(self::id($input, 'kelas_id'))) !== null && AksesNilai::bolehKelas($actor, $kelas),
            default => false,
        };
    }

    /** Penyusunnya sendiri, atau penyetuju/pengelola kurikulum di cakupan unitnya (global scope RencanaAjar). */
    private function bolehRencana(Actor $actor, ?RencanaAjar $rencana): bool
    {
        return $rencana !== null && ($actor->can('rencana_ajar.setujui') || $actor->can('silabus.kelola')
            || ($actor->userId !== null && $rencana->pegawai_id !== null && $rencana->pegawai_id === AksesKelas::pegawaiId($actor->userId)));
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in([self::RAPOR, self::RAPOR_CETAK, self::LEGGER, self::SKL, self::KARTU_UJIAN, self::RENCANA_AJAR, self::REKAP_CBT, self::LEGER_CBT, self::TRANSKRIP])],
            'kelas_id' => ['required_if:jenis,'.self::RAPOR.','.self::LEGGER.','.self::LEGER_CBT, 'nullable', 'integer'],
            'semester' => ['nullable', 'integer', 'in:1,2'],
            'santri_ids' => ['nullable', 'array', 'max:60'],
            'santri_ids.*' => ['integer'],
            'format' => ['nullable', Rule::in(['pdf', 'xlsx'])],
            'rapor_cetak_id' => ['required_if:jenis,'.self::RAPOR_CETAK, 'nullable', 'integer'],
            'skl_id' => ['required_if:jenis,'.self::SKL, 'nullable', 'integer'],
            'ujian_id' => ['required_if:jenis,'.self::KARTU_UJIAN.','.self::REKAP_CBT.','.self::LEGER_CBT, 'nullable', 'integer'],
            'transkrip_id' => ['required_if:jenis,'.self::TRANSKRIP, 'nullable', 'integer'],
            'rencana_ajar_id' => ['required_if:jenis,'.self::RENCANA_AJAR, 'nullable', 'integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $after = array_filter([
            'jenis' => $input['jenis'],
            'kelas_id' => $input['kelas_id'] ?? null,
            'semester' => $input['semester'] ?? null,
            'santri_ids' => $input['santri_ids'] ?? null,
            'format' => $input['format'] ?? null,
            'rapor_cetak_id' => $input['rapor_cetak_id'] ?? null,
            'skl_id' => $input['skl_id'] ?? null,
            'ujian_id' => $input['ujian_id'] ?? null,
            'transkrip_id' => $input['transkrip_id'] ?? null,
            'rencana_ajar_id' => $input['rencana_ajar_id'] ?? null,
        ], fn (mixed $v): bool => $v !== null);

        return ActionResult::ok(data: $after, before: [], after: $after, message: 'Dokumen akademik diunduh.');
    }
}
