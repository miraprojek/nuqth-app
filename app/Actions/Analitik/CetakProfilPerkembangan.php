<?php

namespace App\Actions\Analitik;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\Semester;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Queries\Analitik\ProfilPerkembangan;
use App\Queries\Rapor\DataRaporPondok;
use App\Support\Akademik\AksesNilai;
use App\Support\Dokumen\KopLembaga;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cetak Profil Perkembangan santri (Tahap 12D-1), satu santri atau massal satu rombel (maks. 200), masing-masing
 * dengan kode verifikasi PRF. unik. R1.
 */
final class CetakProfilPerkembangan extends Action
{
    public function __construct(
        private readonly ProfilPerkembangan $profil,
        private readonly VerifikasiDokumenService $layanan,
    ) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak profil perkembangan santri';
    }

    public function permission(): string
    {
        return 'analitik.cetak';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesNilai::bolehKelas($actor, Kelas::query()->withoutGlobalScopes()->find(self::id($input, 'kelas_id')));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'semester' => ['required', Rule::enum(Semester::class)],
            'santri_ids' => ['nullable', 'array', 'max:200'],
            'santri_ids.*' => ['integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->with(['unit' => fn ($q) => $q->withoutGlobalScopes(), 'tahunAjaran' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail((int) $input['kelas_id']);
        $semester = Semester::from((int) $input['semester']);
        $ids = isset($input['santri_ids']) ? array_map('intval', $input['santri_ids']) : null;
        $profil = $this->profil->kelas($kelas, $semester, $ids);

        if ($profil === []) {
            throw ValidationException::withMessages(['santri_ids' => 'Tidak ada santri di rombel ini untuk dicetak.']);
        }

        foreach ($profil as $i => $p) {
            $dok = $this->layanan->terbitkan([
                'jenis' => JenisDokumenVerifikasi::Profil,
                'jalur' => $kelas->tipe_rombel,
                'unit_id' => $kelas->unit_id,
                'subjek_type' => 'santri',
                'subjek_id' => $p['santri_id'],
                'periode_label' => "{$kelas->tahunAjaran->nama} ".($semester === Semester::Ganjil ? 'Ganjil' : 'Genap'),
                'tahun_semester' => substr($kelas->tahunAjaran->nama, 0, 4).'-'.$semester->value,
                'final' => $p['final'],
                'payload' => ['santri' => $p['nis'], 'semester' => $p['semester'], 'tabel' => $p['tabel']],
                'metadata' => ['lembaga' => $kelas->unit->nama, 'pemilik' => VerifikasiDokumenService::samarkanNama((string) $p['nama']), 'kelas' => $kelas->nama],
            ], $actor->userId);
            $profil[$i]['qr'] = ['kode' => $dok->kode, 'url' => $dok->url()];
        }

        $kop = KopLembaga::untuk($kelas->unit);
        $wali = Pegawai::query()->withoutGlobalScopes()->with('user')->find($kelas->wali_kelas_id);

        return ActionResult::ok(
            data: ['kop' => $kop, 'tanggal' => DataRaporPondok::tanggal(now(), $kop['kota'])['id'], 'wali_kelas' => ['nama' => $wali?->user?->name, 'niy' => $wali?->niy],
                'profil' => $profil, 'lembaga' => $kelas->unit->nama, 'kelas' => $kelas->nama, 'tahun_ajaran' => $kelas->tahunAjaran->nama, 'semester' => $semester->value],
            message: 'Profil perkembangan siap diunduh.',
        );
    }
}
