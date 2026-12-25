<?php

namespace App\Actions\Rapor;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\Semester;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Queries\Rapor\DataRaporFormal;
use App\Queries\Rapor\DataRaporPondok;
use App\Support\Akademik\AksesNilai;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cetak rapor 2 versi (Tahap 12D-1): Buku Rapor Pondok TMI (rombel pondok_tmi) atau Rapor Umum Kurikulum Merdeka
 * (rombel formal). Menyusun data per santri dan menerbitkan kode verifikasi R. (rapor), ASTS., KHS. lewat mesin QR
 * terpadu (D-164). PDF dirender pemanggil dari `data.buku` sesuai `data.versi`.
 * Diaudit sebagai unduhan berisi data pribadi. R1.
 */
final class CetakDokumenRapor extends Action
{
    public const BAGIAN = ['sampul', 'lembaga', 'identitas', 'pas-id', 'pas-ar', 'pas-en', 'asts', 'khs'];

    public const BUKU = ['sampul', 'lembaga', 'identitas', 'pas-id', 'pas-ar', 'pas-en'];

    /** Rapor Umum Kurikulum Merdeka (rombel formal SMP/SMA/SMK). */
    public const BAGIAN_FORMAL = ['sampul', 'identitas-sekolah', 'identitas-peserta', 'hasil-belajar'];

    public function __construct(
        private readonly DataRaporPondok $data,
        private readonly DataRaporFormal $formal,
        private readonly VerifikasiDokumenService $layanan,
    ) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak dokumen rapor pondok';
    }

    public function permission(): string
    {
        return 'rapor.cetak';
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
            'bagian' => ['required', 'array', 'min:1'],
            'bagian.*' => ['string', Rule::in(array_unique([...self::BAGIAN, ...self::BAGIAN_FORMAL]))],
            'santri_ids' => ['nullable', 'array', 'max:200'],
            'santri_ids.*' => ['integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail((int) $input['kelas_id']);

        $pondok = $kelas->tipe_rombel === TipeRombel::PondokTmi;
        $semester = Semester::from((int) $input['semester']);
        $bagian = array_values(array_intersect($pondok ? self::BAGIAN : self::BAGIAN_FORMAL, $input['bagian']));

        if ($bagian === []) {
            throw ValidationException::withMessages(['bagian' => $pondok
                ? 'Bagian ini tidak ada di Buku Rapor Pondok TMI.'
                : 'Rombel formal memakai Rapor Kurikulum Merdeka (sampul, identitas sekolah, identitas peserta, hasil belajar); Buku Rapor Pondok hanya untuk rombel Pondok TMI.']);
        }

        $ids = isset($input['santri_ids']) ? array_map('intval', $input['santri_ids']) : null;
        $buku = $pondok ? $this->data->kelas($kelas, $semester, $ids) : $this->formal->kelas($kelas, $semester, $ids);

        if ($buku === []) {
            throw ValidationException::withMessages(['santri_ids' => 'Tidak ada santri di rombel ini untuk dicetak.']);
        }

        $periode = "{$buku[0]['tahun_ajaran']} ".($semester === Semester::Ganjil ? 'Ganjil' : 'Genap');
        $ts = substr((string) $buku[0]['tahun_ajaran'], 0, 4).'-'.$semester->value;

        foreach ($buku as $i => $b) {
            $buku[$i]['qr'] = [
                'rapor' => $this->terbit($actor, $pondok ? JenisDokumenVerifikasi::RaporPondok : JenisDokumenVerifikasi::RaporFormal, $kelas, $b, $periode, $ts, self::payloadRapor($b)),
                'asts' => in_array('asts', $bagian, true) ? $this->terbit($actor, JenisDokumenVerifikasi::Asts, $kelas, $b, $periode, $ts, self::payloadAsts($b), false) : null,
                'khs' => in_array('khs', $bagian, true) ? $this->terbit($actor, JenisDokumenVerifikasi::Khs, $kelas, $b, $periode, $ts, self::payloadKhs($b)) : null,
            ];
        }

        return ActionResult::ok(
            data: ['versi' => $pondok ? 'pondok' : 'formal', 'buku' => $buku, 'bagian' => $bagian, 'kelas' => $kelas->nama, 'semester' => $semester->value],
            message: 'Dokumen rapor siap diunduh.',
        );
    }

    /**
     * @param  array<string, mixed>  $b
     * @param  array<string, mixed>  $payload
     * @return array{kode: string, url: string}
     */
    private function terbit(Actor $actor, JenisDokumenVerifikasi $jenis, Kelas $kelas, array $b, string $periode, string $ts, array $payload, ?bool $final = null): array
    {
        $dok = $this->layanan->terbitkan([
            'jenis' => $jenis,
            'jalur' => $kelas->tipe_rombel,
            'unit_id' => $kelas->unit_id,
            'subjek_type' => 'santri',
            'subjek_id' => (int) $b['santri_id'],
            'periode_label' => $periode,
            'tahun_semester' => $ts,
            'nomor_dokumen' => in_array($jenis, [JenisDokumenVerifikasi::RaporPondok, JenisDokumenVerifikasi::RaporFormal], true) ? $b['nomor'] : null,
            'final' => $final ?? (bool) $b['final'],
            'payload' => $payload,
            'metadata' => [
                'lembaga' => $b['lembaga']['nama'] ?? $b['sekolah']['nama'],
                'pemilik' => VerifikasiDokumenService::samarkanNama((string) ($b['santri']['nama'] ?? $b['peserta']['nama'])),
                'kelas' => $kelas->nama,
            ],
        ], $actor->userId);

        return ['kode' => $dok->kode, 'url' => $dok->url()];
    }

    /**
     * Sidik isi rapor: identitas + nilai tiap mapel + rekap (perubahan nilai → kode baru, yang lama DIGANTI).
     *
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private static function payloadRapor(array $b): array
    {
        return [
            'santri' => $b['santri']['nis'] ?? $b['peserta']['nis'], 'kelas' => $b['kelas']['nama'], 'ta' => $b['tahun_ajaran'], 'semester' => $b['semester'],
            'nilai' => self::nilai($b['grup']), 'rata' => $b['rata'], 'jumlah' => $b['jumlah'] ?? null, 'nomor' => $b['nomor'],
            'kehadiran' => $b['kehadiran'], 'final' => $b['final'],
        ];
    }

    /**
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private static function payloadAsts(array $b): array
    {
        return ['santri' => $b['santri']['nis'], 'kelas' => $b['kelas']['nama'], 'ta' => $b['tahun_ajaran'], 'semester' => $b['semester'], 'asts' => self::nilai($b['asts']['grup'])];
    }

    /**
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    private static function payloadKhs(array $b): array
    {
        $khs = [];

        foreach ($b['grup'] as $g) {
            foreach ($g['mapel'] as $m) {
                $khs[] = [$m['nama'], $m['khs']['mentah'] ?? null, $m['nilai']];
            }
        }

        return ['santri' => $b['santri']['nis'], 'kelas' => $b['kelas']['nama'], 'ta' => $b['tahun_ajaran'], 'semester' => $b['semester'], 'bobot' => $b['khs']['bobot'], 'khs' => $khs, 'final' => $b['final']];
    }

    /**
     * @param  list<array{mapel: list<array<string, mixed>>}>  $grup
     * @return list<array{0: string, 1: float|null}>
     */
    private static function nilai(array $grup): array
    {
        $hasil = [];

        foreach ($grup as $g) {
            foreach ($g['mapel'] as $m) {
                $hasil[] = [(string) $m['nama'], $m['nilai']];
            }
        }

        return $hasil;
    }
}
