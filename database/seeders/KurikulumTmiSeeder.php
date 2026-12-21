<?php

namespace Database\Seeders;

use App\Actions\Akademik\AturIntegrasiMapel;
use App\Actions\Akademik\BuatMapel;
use App\Actions\Kurikulum\AturPemetaanSilabus;
use App\Actions\Kurikulum\SimpanBidangStudi;
use App\Actions\Kurikulum\SimpanSilabus;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\Jenjang;
use App\Enums\TipeRombel;
use App\Models\BidangStudi;
use App\Models\Mapel;
use App\Models\MapelIntegrasi;
use App\Models\Silabus;
use App\Models\SilabusPemetaan;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Support\Kurikulum\DokumenKurikulum;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Kurikulum TMI & Kurikulum Merdeka dari database/data/kurikulum-tmi.md (Tahap 12B, D-140): 8 bidang studi, 29 mapel TMI
 * dengan silabus Semester 1 & 2, pemetaan kelas intensif, dan mapel SMP/SMA/SMK TKJ.
 *
 * Aman dijalankan ulang: silabus, pemetaan, dan mapel yang sudah ada tidak ditimpa. Unit yang belum ada dilewati.
 */
class KurikulumTmiSeeder extends Seeder
{
    /** Kode mapel menurut nomor di dokumen; NHW/SHF/TFS/HDS/FIQ sama dengan mapel yang sudah dipakai pondok. */
    public const KODE = [
        1 => 'IML', 2 => 'TML', 3 => 'INS', 4 => 'MTL', 5 => 'NHW', 6 => 'SHF', 7 => 'BLG', 8 => 'TAL', 9 => 'QUR', 10 => 'TJW',
        11 => 'TRJ', 12 => 'TFS', 13 => 'HDS', 14 => 'MSH', 15 => 'FIQ', 16 => 'USF', 17 => 'FRD', 18 => 'THD', 19 => 'DIN', 20 => 'ADY',
        21 => 'TRI', 22 => 'MHF', 23 => 'MTQ', 24 => 'TRB', 25 => 'KHT', 26 => 'RDG', 27 => 'GRM', 28 => 'DCT', 29 => 'CMP',
    ];

    private const KODE_BIDANG = [
        'Bahasa Arab' => 'TMI-ARB', 'Dirasah Islamiyah' => 'TMI-DRS', 'Al-Mahfudzot' => 'TMI-MHF', 'At-Tarbiyah (Keguruan)' => 'TMI-TRB',
        'Mantiq' => 'TMI-MTQ', "Al-Khot al-'Aroby" => 'TMI-KHT', 'Bahasa Inggris' => 'TMI-ING', 'Mata Pelajaran Umum' => 'TMI-UMM',
    ];

    /** jenjang|kelompok => [kode bidang, nama, fase, tingkat awal, tingkat akhir] */
    private const KELOMPOK_FORMAL = [
        'SMP|Fase D' => ['SMP-D', 'SMP — Fase D', 'D', 7, 9],
        'SMA|Wajib' => ['SMA-W', 'SMA — Umum Wajib', 'E–F', 10, 12],
        'SMA|Kokurikuler' => ['SMA-W', 'SMA — Umum Wajib', 'E–F', 10, 12],
        'SMA|Pilihan MIPA' => ['SMA-MIPA', 'SMA — Pilihan MIPA', 'F', 11, 12],
        'SMA|Pilihan IPS' => ['SMA-IPS', 'SMA — Pilihan IPS', 'F', 11, 12],
        'SMK|Umum' => ['SMK-U', 'SMK — Umum', 'E–F', 10, 12],
        'SMK|Kokurikuler' => ['SMK-U', 'SMK — Umum', 'E–F', 10, 12],
        'SMK|Kejuruan (Fase E)' => ['SMK-K', 'SMK — Kejuruan TKJ', 'E–F', 10, 10],
        'SMK|Kejuruan (Fase F)' => ['SMK-K', 'SMK — Kejuruan TKJ', 'E–F', 11, 12],
    ];

    /** Awal nama mapel formal => kode (kode yang sudah dipakai sekolah tidak digandakan). */
    private const KODE_FORMAL = [
        'Pendidikan Pancasila' => 'PPN', 'Bahasa Indonesia' => 'BIN', 'Matematika' => 'MTK', 'Ilmu Pengetahuan Alam' => 'IPA', 'Ilmu Pengetahuan Sosial' => 'IPS',
        'Informatika' => 'INF', 'P5' => 'P5', 'Fisika' => 'FIS', 'Kimia' => 'KIM', 'Biologi' => 'BIO', 'Sosiologi' => 'SOS', 'Ekonomi' => 'EKO', 'Sejarah' => 'SEJ',
        'Geografi' => 'GEO', 'Projek IPAS' => 'IPAS', 'Dasar-Dasar TJKT' => 'TJKT', 'Konsentrasi Keahlian' => 'KTKJ', 'Projek Kreatif' => 'PKK', 'Praktik Kerja Lapangan' => 'PKL',
    ];

    private ActionRunner $runner;

    /** @var array<string, int> kode bidang studi => id */
    private array $bidang = [];

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;
        $dokumen = new DokumenKurikulum;

        foreach ($dokumen->bidang() as $i => $b) {
            $kode = self::KODE_BIDANG[$b['nama']] ?? throw new RuntimeException("Bidang studi {$b['nama']} tidak dikenal.");
            $this->bidang($kode, $b['nama'], $kode === 'TMI-UMM' ? TipeRombel::Formal : TipeRombel::PondokTmi, null, $i + 1, $b['sks_biasa'], $b['sks_intensif']);
        }

        foreach (Unit::query()->withoutGlobalScopes()->where('jenjang', Jenjang::Tmi->value)->get() as $unit) {
            $this->tmi($unit, $dokumen);
        }

        $this->formal($dokumen);
    }

    private function tmi(Unit $unit, DokumenKurikulum $dokumen): void
    {
        $ta = $this->tahun($unit);

        if ($ta === null) {
            return;
        }

        foreach ($dokumen->mapelTmi() as $m) {
            $mapel = $this->mapel($unit, self::KODE[$m['no']], [
                'nama' => $m['nama'], 'nama_arab' => $m['nama_arab'], 'kelompok' => 'diniyah', 'rumpun' => 'kepesantrenan_tmi',
                'bidang_studi_id' => $this->bidang[self::KODE_BIDANG[$m['bidang']]], 'bobot_sks' => $m['sks'],
                'bahasa_pengantar' => $m['bidang'] === 'Bahasa Inggris' ? 'inggris' : 'arab', 'urutan' => 10 + $m['no'],
            ]);
            $id = [];

            foreach ($m['baris'] as $b) {
                $id["{$b['jalur']}-{$b['tingkat']}"] = $this->silabus($mapel, $ta, [
                    'jalur' => $b['jalur'], 'tingkat' => $b['tingkat'], 'tujuan_pembelajaran' => $m['tujuan'], 'kitab_pegangan' => $m['kitab'],
                    'butir' => array_map(fn (array $x): array => array_filter(['semester' => $x['semester'], 'cabang_ilmu' => $x['cabang'], 'materi' => $x['materi']], fn (mixed $v): bool => $v !== null), $b['butir']),
                ]);
            }

            foreach ($m['pemetaan'] as $tingkat => $alokasi) {
                foreach ([1, 2] as $semester) {
                    $sumber = array_values(array_filter($alokasi, fn (array $a): bool => $a['semester'] === $semester));
                    $kunci = ['mapel_id' => $mapel->id, 'tahun_ajaran' => $ta, 'tingkat' => $tingkat, 'semester' => $semester];

                    if ($sumber !== [] && ! SilabusPemetaan::query()->where($kunci)->exists()) {
                        $this->jalankan(AturPemetaanSilabus::class, [...$kunci, 'sumber' => array_map(
                            fn (array $a): array => ['silabus_id' => $id["biasa-{$a['tingkat']}"], 'semester_sumber' => $a['sumber'], 'catatan' => $a['catatan']], $sumber,
                        )]);
                    }
                }
            }
        }

        // Dictation (0 SKS) melebur ke Reading & Grammar: tanpa jadwal sendiri.
        $kode = Mapel::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->pluck('id', 'kode');

        if (! MapelIntegrasi::query()->where('mapel_id', $kode['DCT'])->where('tahun_ajaran', $ta)->exists()) {
            $this->jalankan(AturIntegrasiMapel::class, ['mapel_id' => $kode['DCT'], 'tahun_ajaran' => $ta, 'mode' => 'terintegrasi', 'induk_ids' => [$kode['RDG'], $kode['GRM']]]);
        }
    }

    private function formal(DokumenKurikulum $dokumen): void
    {
        foreach ($dokumen->mapelFormal() as $i => $m) {
            [$kode, $nama, $fase, $awal, $akhir] = self::KELOMPOK_FORMAL["{$m['jenjang']}|{$m['kelompok']}"] ?? throw new RuntimeException("Kelompok {$m['jenjang']} {$m['kelompok']} tidak dikenal.");
            $bidangId = $this->bidang($kode, $nama, TipeRombel::Formal, $fase, 20 + (int) array_search($kode, array_unique(array_column(self::KELOMPOK_FORMAL, 0)), true));
            $kodeMapel = collect(self::KODE_FORMAL)->first(fn (string $k, string $awalan): bool => str_starts_with($m['nama'], $awalan)) ?? throw new RuntimeException("Mapel {$m['nama']} tidak dikenal.");

            foreach (Unit::query()->withoutGlobalScopes()->where('jenjang', mb_strtolower($m['jenjang']))->get() as $unit) {
                $ta = $this->tahun($unit);

                if ($ta === null) {
                    continue;
                }

                $kejuruan = str_starts_with($m['kelompok'], 'Kejuruan');
                $mapel = $this->mapel($unit, $kodeMapel, [
                    'nama' => $m['nama'], 'kelompok' => $kejuruan ? 'kejuruan' : 'umum', 'rumpun' => $kejuruan ? 'kejuruan_formal' : 'umum_terintegrasi',
                    'is_kokurikuler' => $kodeMapel === 'P5', 'bidang_studi_id' => $bidangId, 'bahasa_pengantar' => 'indonesia', 'urutan' => 10 + $i,
                ]);
                $this->silabus($mapel, $ta, [
                    'jalur' => 'formal', 'tingkat' => $kodeMapel === 'PKL' ? 12 : $awal, 'tingkat_akhir' => $akhir,
                    'butir' => array_map(fn (string $cp): array => ['materi' => $cp], $m['cp']),
                ]);
            }
        }
    }

    private function bidang(string $kode, string $nama, TipeRombel $jalur, ?string $fase, int $urutan, ?int $biasa = null, ?int $intensif = null): int
    {
        return $this->bidang[$kode] ??= BidangStudi::query()->where('kode', $kode)->first()->id ?? (int) $this->jalankan(SimpanBidangStudi::class, [
            'kode' => $kode, 'nama' => $nama, 'jalur' => $jalur->value, 'fase' => $fase, 'urutan' => $urutan, 'sks_biasa' => $biasa, 'sks_intensif' => $intensif,
        ])->data['id'];
    }

    /** @param  array<string, mixed>  $data */
    private function mapel(Unit $unit, string $kode, array $data): Mapel
    {
        $mapel = Mapel::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->where('kode', $kode)->whereNull('deleted_at')->first();

        if ($mapel === null) {
            $this->jalankan(BuatMapel::class, array_filter(['unit_id' => $unit->id, 'kode' => $kode, 'kkm' => 70, ...$data], fn (mixed $v): bool => $v !== null));

            return Mapel::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->where('kode', $kode)->whereNull('deleted_at')->firstOrFail();
        }

        // Mapel lama hanya dilengkapi bidang studinya; nama dan KKM milik pondok dibiarkan.
        if ($mapel->bidang_studi_id === null && $mapel->rumpun->value === $data['rumpun']) {
            $mapel->update(['bidang_studi_id' => $data['bidang_studi_id']]);
        }

        return $mapel;
    }

    /** @param  array<string, mixed>  $data */
    private function silabus(Mapel $mapel, string $ta, array $data): int
    {
        $ada = Silabus::query()->withoutGlobalScopes()->where(['mapel_id' => $mapel->id, 'tahun_ajaran' => $ta, 'jalur' => $data['jalur'], 'tingkat' => $data['tingkat']])->first();

        return $ada->id ?? (int) $this->jalankan(SimpanSilabus::class, ['mapel_id' => $mapel->id, 'tahun_ajaran' => $ta, ...$data])->data['id'];
    }

    private function tahun(Unit $unit): ?string
    {
        return TahunAjaran::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->where('is_aktif', true)->first()?->nama;
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input): ActionResult
    {
        $hasil = $this->runner->run(app($action), Actor::system(), $input);

        return $hasil->isOk() ? $hasil : throw new RuntimeException("KurikulumTmiSeeder: {$action} gagal — {$hasil->message}");
    }
}
