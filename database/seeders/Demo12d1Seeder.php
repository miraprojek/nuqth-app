<?php

namespace Database\Seeders;

use App\Actions\Akademik\Nilai\FinalkanNilai;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Actions\Akademik\Rapor\FinalkanRapor;
use App\Actions\Akademik\Rapor\SimpanCatatanRapor;
use App\Actions\Akademik\Rapor\TerbitkanRapor;
use App\Actions\Analitik\CetakLaporanAnalitik;
use App\Actions\Rapor\CetakDokumenRapor;
use App\Actions\Rapor\TerbitkanAsts;
use App\Actions\Verifikasi\CabutVerifikasiDokumen;
use App\Actions\Verifikasi\TerbitkanVerifikasiDokumen;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\ProfilJam;
use App\Enums\Semester;
use App\Enums\TipeRombel;
use App\Models\DokumenVerifikasi;
use App\Models\Kelas;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\Rapor;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Queries\Akademik\DataRapor;
use App\Queries\Akademik\LembarNilai;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data demo Tahap 12D-1: identitas unit (rapor formal), program/konsentrasi SMK, nilai + rapor terbit rombel Pondok 3A
 * (kepribadian, catatan AR/EN) dan formal 11A (capaian, kokurikuler, PKL), riwayat semester beku agar tren & EWS
 * merah/kuning/hijau hidup, ASTS terbit 1A, serta dokumen verifikasi SAH/DIGANTI/DICABUT. Lewat Action; idempoten.
 */
class Demo12d1Seeder extends Seeder
{
    /** Selisih rata-rata semester lalu per pola santri (i % 5): +10/+7 = turun (EWS), negatif = naik. */
    private const SELISIH = [-2.0, -3.0, -1.0, 7.0, 10.0];

    /** Dasar nilai per pola santri; pola 4 sengaja di bawah KKM. */
    private const DASAR = [88, 82, 77, 74, 58];

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        if (DokumenVerifikasi::query()->exists()) {
            $this->command?->info('Data demo 12D-1 sudah ada — dilewati.');

            return;
        }

        $this->runner = $runner;
        // Satu transaksi: kegagalan di tengah tidak meninggalkan nilai final setengah jadi.
        DB::transaction(fn () => $this->isi());
    }

    private function isi(): void
    {
        $this->identitas();

        $pondok = $this->kelasAktif('TMI', '3A');
        $formal = $this->kelasAktif('SMK', '11A');

        // Wali kelas 3A & 11A: peran wali_kelas + sandi demo, agar analitik & rapor rombelnya bisa dicoba (akun tanpa wajib 2FA).
        foreach ([$pondok, $formal] as $kelas) {
            $akun = Pegawai::query()->withoutGlobalScopes()->find($kelas->wali_kelas_id)?->user;
            $akun?->assignRole('wali_kelas');
            $akun?->forceFill(['password' => (string) config('nuqth.demo.admin_password'), 'wajib_ganti_sandi' => false])->save();
        }

        foreach ([$pondok, $formal] as $kelas) {
            $this->isiNilaiDanFinalkan($kelas);
        }

        // Riwayat beku: Pondok Biasa kelas 3 ganjil = Sem 5 → Sem 1–4 dari kelas 1–2; SMK XI ganjil = Sem 3 → Sem 1–2 dari kelas X.
        $this->riwayat($pondok, [['2024/2025', 1, '1A'], ['2025/2026', 2, '2A']]);
        $this->riwayat($formal, [['2025/2026', 10, '10A']]);

        $this->isianRapor($pondok, true);
        $this->isianRapor($formal, false);

        foreach ([$pondok, $formal] as $kelas) {
            $this->jalankan(FinalkanRapor::class, ['kelas_id' => $kelas->id, 'semester' => Semester::Ganjil->value]);
            $this->jalankan(TerbitkanRapor::class, ['kelas_id' => $kelas->id, 'semester' => Semester::Ganjil->value]);
        }

        $satuA = $this->kelasAktif('TMI', '1A');
        $this->jalankan(TerbitkanAsts::class, ['kelas_id' => $satuA->id, 'semester' => Semester::Ganjil->value]);
        $this->dokumenVerifikasi($pondok, $formal);
    }

    private function identitas(): void
    {
        $dasar = ['kode_pos' => '68100', 'desa' => 'Sumbersari', 'kecamatan' => 'Sumbersari', 'kabupaten' => 'Jember', 'provinsi' => 'Jawa Timur',
            'telepon' => '(0331) 000000', 'email' => 'info@nuqth.test', 'website' => 'https://nuqth.test'];

        foreach (Unit::query()->get() as $i => $unit) {
            $unit->update(['identitas' => [...$dasar, 'nss' => sprintf('3020524%05d', 101 + $i)]]);
        }

        foreach (Kelas::query()->withoutGlobalScopes()->whereHas('unit', fn ($q) => $q->whereIn('kode', ['SMP', 'SMK']))->get() as $k) {
            $smk = $k->tingkat >= 10;
            $k->update([
                'fase' => match (true) {
                    $k->tingkat <= 9 => 'D', $k->tingkat === 10 => 'E', default => 'F'
                },
                'program_keahlian' => $smk ? 'Teknik Jaringan Komputer dan Telekomunikasi' : null,
                'konsentrasi_keahlian' => $smk ? 'Teknik Komputer dan Jaringan' : null,
            ]);
        }

        Santri::query()->withoutGlobalScopes()->whereNull('agama')->update(['agama' => 'Islam', 'status_keluarga' => 'Anak kandung']);
    }

    private function kelasAktif(string $unit, string $nama): Kelas
    {
        return Kelas::query()->withoutGlobalScopes()->with(['unit', 'tahunAjaran'])->where('nama', $nama)
            ->whereHas('unit', fn ($q) => $q->where('kode', $unit))->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))
            ->firstOrFail();
    }

    private function isiNilaiDanFinalkan(Kelas $kelas): void
    {
        foreach (MapelKelas::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->orderBy('id')->get()->values() as $m => $mk) {
            $lembar = app(LembarNilai::class)->untuk($mk, Semester::Ganjil);
            $entri = [];

            foreach ($lembar['baris'] as $i => $b) {
                foreach ($lembar['komponen'] as $c => $k) {
                    $entri[] = ['santri_id' => $b['santri_id'], 'komponen_nilai_id' => $k['id'], 'angka' => min(100, self::DASAR[$i % 5] + (($m * 7 + $c * 3 + $i) % 9) - 4)];
                }
            }

            if ($entri !== []) {
                $this->jalankan(SimpanNilai::class, ['mapel_kelas_id' => $mk->id, 'semester' => Semester::Ganjil->value, 'entri' => $entri]);
                $this->jalankan(FinalkanNilai::class, ['mapel_kelas_id' => $mk->id, 'semester' => Semester::Ganjil->value]);
            }
        }
    }

    /**
     * Rapor terbit semester lampau dibuat langsung sebagai baris beku (impor riwayat): isinya salinan snapshot semester
     * berjalan yang digeser SELISIH, sehingga tren & EWS bisa dibaca analitik.
     *
     * @param  list<array{0: string, 1: int, 2: string}>  $daftar  [nama TA, tingkat, nama kelas]
     */
    private function riwayat(Kelas $kelas, array $daftar): void
    {
        $rekap = app(DataRapor::class)->kelas($kelas, Semester::Ganjil);
        $jumlah = count($daftar) * 2;
        $ke = 0;

        foreach ($daftar as [$namaTa, $tingkat, $namaKelas]) {
            $tahun = (int) substr($namaTa, 0, 4);
            $ta = TahunAjaran::query()->firstOrCreate(['unit_id' => $kelas->unit_id, 'nama' => $namaTa],
                ['mulai' => "{$tahun}-07-13", 'selesai' => ($tahun + 1).'-06-20', 'semester_aktif' => Semester::Genap, 'is_aktif' => false]);
            $lalu = Kelas::query()->withoutGlobalScopes()->firstOrCreate(['tahun_ajaran_id' => $ta->id, 'nama' => $namaKelas], [
                'unit_id' => $kelas->unit_id, 'tingkat' => $tingkat, 'tipe_rombel' => $kelas->tipe_rombel, 'program' => $kelas->program,
                'profil_jam' => ProfilJam::Pagi, 'kapasitas' => 36, 'fase' => $kelas->fase,
                'program_keahlian' => $kelas->program_keahlian, 'konsentrasi_keahlian' => $kelas->konsentrasi_keahlian,
            ]);

            foreach ([Semester::Ganjil, Semester::Genap] as $semester) {
                // Semester tepat sebelumnya memakai SELISIH penuh (memicu EWS); makin lama makin jauh (tren landai).
                $faktor = 1 + ($jumlah - 1 - $ke) * 0.25;

                foreach ($rekap['santri'] as $i => $s) {
                    $data = app(DataRapor::class)->snapshot($rekap, $s['santri_id']);
                    $geser = self::SELISIH[$i % 5] * $faktor;
                    $data['mapel'] = array_map(fn (array $m): array => [...$m, 'nilai' => $m['nilai'] === null ? null : round(min(100, $m['nilai'] + $geser), 2)], $data['mapel']);
                    $angka = array_filter(array_column($data['mapel'], 'nilai'), fn ($v): bool => $v !== null);
                    $data['rata'] = $angka === [] ? null : round(array_sum($angka) / count($angka), 2);
                    $data['kelas'] = $namaKelas;
                    $data['tahun_ajaran'] = $namaTa;
                    $data['semester'] = $semester->getLabel();
                    $data['kehadiran'] = ['sakit' => $i % 3, 'izin' => $i % 2, 'alpa' => $i % 5 === 4 ? 6 : 0];

                    Rapor::query()->withoutGlobalScopes()->firstOrCreate(
                        ['santri_id' => $s['santri_id'], 'tahun_ajaran_id' => $ta->id, 'semester' => $semester->value],
                        ['kelas_id' => $lalu->id, 'unit_id' => $kelas->unit_id, 'template' => $rekap['pengaturan']->template, 'status' => 'terbit',
                            'nomor' => sprintf('RIW-%d-%s-%d', $s['santri_id'], str_replace('/', '', $namaTa), $semester->value), 'data' => $data,
                            'difinalkan_pada' => "{$tahun}-12-15", 'diterbitkan_pada' => "{$tahun}-12-20"],
                    );
                }

                $ke++;
            }
        }
    }

    private function isianRapor(Kelas $kelas, bool $pondok): void
    {
        $nilai = ['A', 'B', 'B', 'C'];
        $mapel = MapelKelas::query()->withoutGlobalScopes()->with('mapel')->where('kelas_id', $kelas->id)->orderBy('id')->get();

        foreach (app(LembarNilai::class)->santri($kelas->id) as $i => $s) {
            $input = ['kelas_id' => $kelas->id, 'semester' => Semester::Ganjil->value, 'santri_id' => $s['id'], 'predikat_sikap' => 'baik',
                'sikap' => 'Santun dan menjaga adab.', 'catatan_wali_kelas' => $i % 5 === 4 ? 'Perlu pendampingan belajar dan kehadiran.' : 'Pertahankan prestasi dan kedisiplinan.'];

            $input += $pondok ? [
                'kepribadian' => array_combine(['akhlak', 'kedisiplinan', 'kerajinan', 'kebersihan'], array_map(fn (int $k): string => $nilai[($i + $k) % 4], range(0, 3))),
                'catatan_bahasa' => ['ar' => 'حافظ على اجتهادك وانضباطك.', 'en' => 'Keep up your diligence and discipline.'],
            ] : [
                'capaian' => [(string) $mapel->first()?->mapel_id => 'Menunjukkan penguasaan yang baik dalam memahami konsep dan menerapkannya pada tugas proyek.'],
                'kokurikuler' => [['judul' => 'Gaya Hidup Berkelanjutan', 'tema' => 'P5', 'deskripsi' => 'Merancang kampanye hemat energi di lingkungan sekolah.']],
                'pkl' => $i % 2 === 0 ? [['mitra' => 'PT Jaringan Nusantara', 'lokasi' => 'Jember', 'bulan' => 3, 'keterangan' => 'Instalasi dan pemeliharaan jaringan LAN.']] : [],
            ];

            $this->jalankan(SimpanCatatanRapor::class, $input);
        }
    }

    /** Dokumen ber-QR: rapor/KHS/analitik SAH, satu versi lama DIGANTI, satu DICABUT (R2 + alasan). */
    private function dokumenVerifikasi(Kelas $pondok, Kelas $formal): void
    {
        $sem = Semester::Ganjil->value;
        $this->jalankan(CetakDokumenRapor::class, ['kelas_id' => $pondok->id, 'semester' => $sem, 'bagian' => CetakDokumenRapor::BUKU]);
        $this->jalankan(CetakDokumenRapor::class, ['kelas_id' => $formal->id, 'semester' => $sem, 'bagian' => CetakDokumenRapor::BAGIAN_FORMAL]);
        $this->jalankan(CetakLaporanAnalitik::class, ['jalur' => TipeRombel::PondokTmi->value, 'unit_id' => $pondok->unit_id, 'tahun_ajaran_id' => $pondok->tahun_ajaran_id, 'semester' => $sem]);
        $this->jalankan(CetakLaporanAnalitik::class, ['jalur' => TipeRombel::Formal->value, 'unit_id' => $formal->unit_id, 'tahun_ajaran_id' => $formal->tahun_ajaran_id, 'semester' => $sem, 'kelas_id' => $formal->id]);

        $santri = Santri::query()->withoutGlobalScopes()->findOrFail(app(LembarNilai::class)->santri($pondok->id)[0]['id']);
        $dasar = ['jenis' => 'khs', 'jalur' => TipeRombel::PondokTmi->value, 'unit_id' => $pondok->unit_id, 'subjek_type' => 'santri', 'subjek_id' => $santri->id,
            'periode_label' => 'Demo koreksi KHS', 'tahun_semester' => substr((string) $pondok->tahunAjaran->nama, 0, 4).'-1', 'final' => true,
            'metadata' => ['lembaga' => (string) $pondok->unit->nama, 'pemilik' => VerifikasiDokumenService::samarkanNama($santri->nama)]];

        // Versi kedua dengan isi berbeda menggantikan versi pertama (status DIGANTI) — alur koreksi dokumen.
        $this->jalankan(TerbitkanVerifikasiDokumen::class, [...$dasar, 'payload' => ['versi' => 1]]);
        $this->jalankan(TerbitkanVerifikasiDokumen::class, [...$dasar, 'payload' => ['versi' => 2]]);

        $cabut = DokumenVerifikasi::query()->where('jenis_dokumen', 'analitik')->latest('id')->firstOrFail();
        $this->jalankan(CabutVerifikasiDokumen::class, ['dokumen_verifikasi_id' => $cabut->id, 'alasan' => 'Demo: laporan dicetak ulang dengan cakupan yang benar.']);
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input): ActionResult
    {
        $hasil = $this->runner->run(app($action), Actor::system(), $input);

        return $hasil->isOk() ? $hasil : throw new RuntimeException("Demo12d1Seeder: {$action} gagal — {$hasil->message}");
    }
}
