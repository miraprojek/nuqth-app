<?php

namespace App\Actions\Analitik;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\Semester;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Queries\Analitik\AnalitikHasilBelajar;
use App\Queries\Rapor\DataRaporPondok;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesUnit;
use App\Support\Dokumen\KopLembaga;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cetak Laporan Analitik Hasil Belajar (Tahap 12D-1) per rombel atau seluruh rombel satu jalur di unit, dengan kode
 * verifikasi ANL. (subjek kelas/unit). Cakupan seluruh unit hanya untuk pengguna tanpa batas rombel. R1.
 */
final class CetakLaporanAnalitik extends Action
{
    public function __construct(
        private readonly AnalitikHasilBelajar $analitik,
        private readonly VerifikasiDokumenService $layanan,
    ) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak laporan analitik hasil belajar';
    }

    public function permission(): string
    {
        return 'analitik.cetak';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $kelas = Kelas::query()->withoutGlobalScopes()->find(self::id($input, 'kelas_id'));

        return $kelas !== null
            ? AksesNilai::bolehKelas($actor, $kelas)
            : $actor->isSystem() || (AksesNilai::kelasRaporIds($actor) === null && AksesUnit::boleh($actor, (int) self::id($input, 'unit_id')));
    }

    public function rules(array $input): array
    {
        return [
            'jalur' => ['required', Rule::enum(TipeRombel::class)],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'tahun_ajaran_id' => ['required', 'integer', Rule::exists('tahun_ajaran', 'id')->where('unit_id', $input['unit_id'] ?? 0)],
            'semester' => ['required', Rule::enum(Semester::class)],
            'kelas_id' => ['nullable', 'integer', Rule::exists('kelas', 'id')->where('unit_id', $input['unit_id'] ?? 0)->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jalur = TipeRombel::from($input['jalur']);
        $semester = Semester::from((int) $input['semester']);
        $kelasId = isset($input['kelas_id']) ? (int) $input['kelas_id'] : null;
        $unit = Unit::query()->withoutGlobalScopes()->findOrFail((int) $input['unit_id']);
        $ta = TahunAjaran::query()->withoutGlobalScopes()->findOrFail((int) $input['tahun_ajaran_id']);
        $laporan = $this->analitik->hitung($jalur, $unit->id, $ta->id, $semester, $kelasId);

        if ($laporan['kpi']['santri'] === 0) {
            throw ValidationException::withMessages(['kelas_id' => 'Belum ada santri bernilai pada cakupan ini.']);
        }

        $cakupan = $kelasId !== null ? 'Rombel '.$laporan['rombel'][0] : 'Seluruh rombel '.($jalur === TipeRombel::PondokTmi ? 'Pondok TMI' : 'formal');
        $dok = $this->layanan->terbitkan([
            'jenis' => JenisDokumenVerifikasi::Analitik,
            'jalur' => $jalur,
            'unit_id' => $unit->id,
            'subjek_type' => $kelasId !== null ? 'kelas' : 'unit',
            'subjek_id' => $kelasId ?? $unit->id,
            'periode_label' => "{$ta->nama} ".($semester === Semester::Ganjil ? 'Ganjil' : 'Genap'),
            'tahun_semester' => substr($ta->nama, 0, 4).'-'.$semester->value,
            'final' => ! $laporan['sementara'],
            'payload' => ['kpi' => $laporan['kpi'], 'mapel' => $laporan['mapel'], 'rombel' => $laporan['rombel'], 'semester' => $semester->value, 'ta' => $ta->nama],
            'metadata' => ['lembaga' => $unit->nama, 'cakupan' => $cakupan],
        ], $actor->userId);

        $kop = KopLembaga::untuk($unit);

        return ActionResult::ok(
            data: [
                'kop' => $kop, 'tanggal' => DataRaporPondok::tanggal(now(), $kop['kota'])['id'],
                'seluruh' => $kelasId === null,
                'laporan' => $laporan, 'lembaga' => $unit->nama, 'jalur' => $jalur->value, 'cakupan' => $cakupan,
                'tahun_ajaran' => $ta->nama, 'semester' => $semester->value, 'qr' => ['kode' => $dok->kode, 'url' => $dok->url()],
            ],
            message: 'Laporan analitik siap diunduh.',
        );
    }
}
