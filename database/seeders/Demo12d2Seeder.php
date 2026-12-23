<?php

namespace Database\Seeders;

use App\Actions\Alumni\KonversiAlumni;
use App\Actions\Alumni\SimpanBerkasAlumni;
use App\Actions\Alumni\SimpanRiwayatTracer;
use App\Actions\Ijazah\AjukanIjazah;
use App\Actions\Ijazah\ArsipkanIjazahUmum;
use App\Actions\Ijazah\BeriDispensasiIjazah;
use App\Actions\Ijazah\SetujuiTerbitkanIjazah;
use App\Actions\Ijazah\SimpanKomponenUjianPraktik;
use App\Actions\Ijazah\SimpanPengaturanIjazah;
use App\Actions\Ijazah\VerifikasiAkademikIjazah;
use App\Actions\Ijazah\VerifikasiIjazahUmum;
use App\Actions\Ijazah\VerifikasiKeuanganIjazah;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Actions\Komunikasi\Alumni\SimpanAlumni;
use App\Actions\Transkrip\SimpanNilaiUjianPraktik;
use App\Actions\Transkrip\SimpanNilaiUjianSekolah;
use App\Actions\Transkrip\TerbitkanTranskrip;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\HubunganWali;
use App\Enums\JenisKelamin;
use App\Enums\Jenjang;
use App\Enums\ProfilJam;
use App\Enums\ProgramTmi;
use App\Enums\Semester;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Enums\SyaratIjazah;
use App\Enums\TipeRombel;
use App\Models\Alumni;
use App\Models\IjazahPengajuan;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\KomponenUjianPraktik;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\NilaiUjianPraktik;
use App\Models\PengaturanIjazah;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\Santri;
use App\Models\TagihanJenis;
use App\Models\TahunAjaran;
use App\Models\Transkrip;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wali;
use App\Support\Dokumen\BerkasPrivat;
use App\Support\Ijazah\OrnamenIjazah;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demo Tahap 12D-2: empat lulusan (Biasa 12 semester & Intensif 6 semester, putra dan putri, lengkap SMP/SMK dan nilai
 * ujian sekolah) dengan transkrip ber-QR; empat pengajuan ijazah (terbit, siap terbit, berdispensasi, tertahan tunggakan); alumni lama
 * Angkatan 1 tanpa data santri dengan scan, akun Portal (alumni@nuqth.test), dan riwayat tracer. Idempoten: santri bernomor induk demo yang sudah ada tidak disentuh lagi.
 */
class Demo12d2Seeder extends Seeder
{
    private const LULUS = '2026-06-20';

    /** nis => [nama, nama Arab, putri, program, dasar nilai, ayah, ayah Arab, tempat lahir, tempat lahir Arab, tanggal lahir] */
    public const LULUSAN = [
        '26LLS001' => ['Ahmad Fauzan Hidayat', 'أحمد فوزان هداية', false, ProgramTmi::Biasa, 86, 'Zulkarnain Hidayat', 'ذو القرنين هداية', 'Bogor', 'بوغور', '2008-05-17'],
        '26LLS002' => ['Zahra Salsabila Rahman', 'زهراء سلسبيلا رحمن', true, ProgramTmi::Intensif, 91, 'Abdurrahman Hakim', 'عبد الرحمن حكيم', 'Ponorogo', 'بونوروغو', '2007-11-02'],
        '26LLS003' => ['Umar Maulana Shiddiq', 'عمر مولانا صديق', false, ProgramTmi::Intensif, 79, 'Hanif Shiddiq', 'حنيف صديق', 'Madiun', 'ماديون', '2007-08-23'],
        '26LLS004' => ['Najwa Fatimah Nasution', 'نجوى فاطمة ناسوتيون', true, ProgramTmi::Biasa, 83, 'Yusuf Nasution', 'يوسف ناسوتيون', 'Medan', 'ميدان', '2008-02-11'],
    ];

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;

        DB::transaction(function (): void {
            $this->lulusan();
            $this->praktik();
            $this->transkrip();
            $this->pengaturan();
            $this->pengajuan();
            $this->alumni();
        });
    }

    private function lulusan(): void
    {
        foreach (array_keys(self::LULUSAN) as $i => $nis) {
            if (Santri::query()->withoutGlobalScopes()->withTrashed()->where('nis', $nis)->exists()) {
                continue;
            }

            [$nama, $arab, $putri, $program, $dasar, $ayah, , $tempat, , $lahir] = self::LULUSAN[$nis];
            $tmi = $this->unit('TMI');
            $santri = Santri::query()->create([
                'unit_id' => $tmi->id, 'nis' => $nis, 'nisn' => '00'.(81234560 + $i), 'nama' => $nama, 'nama_arab' => $arab,
                'jk' => $putri ? JenisKelamin::P : JenisKelamin::L, 'tempat_lahir' => $tempat, 'tanggal_lahir' => $lahir, 'agama' => 'Islam',
                'status' => StatusSantri::Lulus, 'tanggal_masuk' => $program === ProgramTmi::Biasa ? '2020-07-13' : '2023-07-13',
                'alamat' => 'Jl. Pesantren No. 1', 'kabupaten' => 'Ponorogo', 'provinsi' => 'Jawa Timur',
            ]);
            $foto = "foto/santri/demo-{$santri->id}.jpg";
            Storage::disk('local')->put($foto, Demo12d1Seeder::gambarFoto($i, $putri));
            $santri->forceFill(['foto' => $foto])->save();
            $w = Wali::query()->create(['nama' => $ayah, 'hubungan' => HubunganWali::Ayah, 'pekerjaan' => 'Wiraswasta', 'alamat' => $santri->alamat]);
            $santri->wali()->attach($w->id, ['hubungan' => HubunganWali::Ayah->value, 'is_utama' => true, 'boleh_terima_notif' => false]);

            if ($program === ProgramTmi::Biasa) {
                $this->riwayat($santri, $tmi, $program, [2020 => 1, 2021 => 2, 2022 => 3, 2023 => 4, 2024 => 5, 2025 => 6], $dasar);
                $this->riwayat($santri, $this->unit('SMP'), null, [2020 => 7, 2021 => 8, 2022 => 9], $dasar - 2);
            } else {
                $this->riwayat($santri, $tmi, $program, [2023 => 1, 2024 => 3, 2025 => 6], $dasar);
            }

            $this->riwayat($santri, $this->unit('SMK'), null, [2023 => 10, 2024 => 11, 2025 => 12], $dasar - 1);
        }
    }

    /**
     * Riwayat rombel dan rapor terbit lampau sebagai baris beku (impor riwayat), satu tingkat per tahun ajaran.
     *
     * @param  array<int, int>  $tahun  tahun mulai → tingkat
     */
    private function riwayat(Santri $santri, Unit $unit, ?ProgramTmi $program, array $tahun, int $dasar): void
    {
        $mapel = Mapel::query()->withoutGlobalScopes()->with(['bidangStudi' => fn ($q) => $q->withoutGlobalScopes()])->where('unit_id', $unit->id)
            ->where('is_kokurikuler', false)->get()->sortBy(fn (Mapel $m): string => sprintf('%03d-%03d-%05d', $m->bidangStudi->urutan ?? 999, $m->urutan ?? 0, $m->id))->values();
        $akhir = array_key_last($tahun);
        $pondok = $program !== null;
        $kelas = null;

        foreach ($tahun as $t => $tingkat) {
            $ta = TahunAjaran::query()->withoutGlobalScopes()->firstOrCreate(['unit_id' => $unit->id, 'nama' => $t.'/'.($t + 1)],
                ['mulai' => "{$t}-07-13", 'selesai' => ($t + 1).'-06-20', 'semester_aktif' => Semester::Genap, 'is_aktif' => false]);
            $smk = $unit->jenjang === Jenjang::Smk;
            $nama = $program === ProgramTmi::Intensif ? "{$tingkat} Int A" : $tingkat.'A';
            $kelas = Kelas::query()->withoutGlobalScopes()->firstOrCreate(['tahun_ajaran_id' => $ta->id, 'nama' => $nama], [
                'unit_id' => $unit->id, 'tingkat' => $tingkat, 'tipe_rombel' => $pondok ? TipeRombel::PondokTmi : TipeRombel::Formal, 'program' => $program,
                'profil_jam' => ProfilJam::Pagi, 'kapasitas' => 36, 'fase' => $pondok ? null : ($tingkat <= 9 ? 'D' : ($tingkat === 10 ? 'E' : 'F')),
                'program_keahlian' => $smk ? 'Teknik Jaringan Komputer dan Telekomunikasi' : null, 'konsentrasi_keahlian' => $smk ? 'Teknik Komputer dan Jaringan' : null,
            ]);
            KelasSantri::query()->create(['kelas_id' => $kelas->id, 'santri_id' => $santri->id, 'tahun_ajaran_id' => $ta->id, 'mulai' => "{$t}-07-13", 'selesai' => ($t + 1).'-06-20',
                'status' => $t === $akhir ? StatusKelasSantri::Lulus : StatusKelasSantri::Naik]);
            $urutan = $t - (int) array_key_first($tahun);

            foreach ([1, 2] as $smt) {
                $isi = [];

                foreach ($mapel as $m => $mp) {
                    // Sebagian mapel hanya diajarkan di tahun awal atau akhir, supaya kolom "–" ikut terlihat.
                    if (($m % 7 === 3 && $urutan === 0) || ($m % 9 === 5 && $t === $akhir)) {
                        continue;
                    }

                    $isi[] = [
                        'mapel_id' => $mp->id, 'nama' => $mp->nama, 'nama_arab' => $mp->nama_arab, 'nama_inggris' => null, 'kelompok' => $mp->kelompok->value,
                        'bidang' => $mp->bidangStudi?->only(['nama', 'nama_arab', 'nama_inggris']), 'kkm' => $mp->kkm,
                        'nilai' => (float) min(99, $dasar + ($m * 5 + $urutan * 2 + $smt + $santri->id) % 13 - 6),
                    ];
                }

                $rata = round(array_sum(array_column($isi, 'nilai')) / max(1, count($isi)), 2);
                Rapor::query()->withoutGlobalScopes()->create([
                    'santri_id' => $santri->id, 'kelas_id' => $kelas->id, 'unit_id' => $unit->id, 'tahun_ajaran_id' => $ta->id, 'semester' => $smt,
                    'template' => PengaturanRapor::untukUnit($unit->id)->template, 'status' => 'terbit', 'nomor' => "RIW-{$santri->id}-{$unit->kode}-{$t}-{$smt}",
                    'data' => ['santri' => ['nis' => $santri->nis, 'nisn' => $santri->nisn, 'nama' => $santri->nama], 'kelas' => ['nama' => $nama, 'tingkat' => $tingkat],
                        'tahun_ajaran' => $ta->nama, 'semester' => $smt, 'mapel' => $isi, 'rata' => $rata, 'kehadiran' => ['sakit' => 1, 'izin' => 0, 'alpa' => 0]],
                    'difinalkan_pada' => ($smt === 1 ? $t.'-12-15' : ($t + 1).'-06-10'), 'diterbitkan_pada' => ($smt === 1 ? $t.'-12-20' : ($t + 1).'-06-15'),
                ]);
            }
        }

        if ($kelas !== null) {
            $this->ujianSekolah($santri, $kelas, $mapel->all(), $dasar);
        }
    }

    /**
     * Ujian Sekolah (formal) atau Niha'i (pondok).
     *
     * @param  list<Mapel>  $mapel  mapel ke-3 dst. sengaja ada yang tidak diujikan
     */
    private function ujianSekolah(Santri $santri, Kelas $kelas, array $mapel, int $dasar): void
    {
        foreach ($mapel as $i => $m) {
            if ($i % 3 === 2) {
                continue;
            }

            MapelKelas::query()->withoutGlobalScopes()->firstOrCreate(['kelas_id' => $kelas->id, 'mapel_id' => $m->id], ['jam_per_minggu' => 2]);
            $this->jalankan(SimpanNilaiUjianSekolah::class, ['kelas_id' => $kelas->id, 'mapel_id' => $m->id, 'nilai' => [['santri_id' => $santri->id, 'nilai' => min(98, $dasar + $i % 8 - 2)]]]);
        }
    }

    /** Lima komponen Ujian Praktik dan nilainya untuk empat lulusan (D-187). */
    private function praktik(): void
    {
        $tmi = $this->unit('TMI');

        if (KomponenUjianPraktik::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->doesntExist()) {
            $this->jalankan(SimpanKomponenUjianPraktik::class, ['unit_id' => $tmi->id, 'komponen' => array_map(fn (array $k, int $i): array => [
                'kode' => $k[0], 'nama_id' => $k[1], 'nama_ar' => $k[2], 'nama_en' => $k[3], 'kkm' => 70, 'urutan' => $i + 1, 'aktif' => true, 'wajib_lulus' => $k[4], 'masuk_kumulatif' => true,
            ], $k = [
                ['AMT', 'Amaliyatut Tadris', 'عملية التدريس', 'Teaching Practice', true],
                ['FTK', 'Fathul Kutub', 'فتح الكتب', 'Classical Text Reading', true],
                ['IBA', 'Ibadah Amaliyah', 'العبادة العملية', 'Practical Worship', true],
                ['KHT', 'Khithabah', 'الخطابة', 'Public Speaking', false],
                ['KTI', 'Karya Tulis Ilmiah', 'كتابة البحث العلمي', 'Scientific Paper', true],
            ], array_keys($k))]);
        }

        $komponen = KomponenUjianPraktik::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->where('aktif', true)->orderBy('urutan')->pluck('id');

        foreach (Santri::query()->withoutGlobalScopes()->whereIn('nis', array_keys(self::LULUSAN))->get() as $s) {
            if (NilaiUjianPraktik::query()->withoutGlobalScopes()->where('santri_id', $s->id)->exists()) {
                continue;
            }

            $kelas = KelasSantri::query()->where('santri_id', $s->id)->where('tipe_rombel', TipeRombel::PondokTmi->value)->where('status', StatusKelasSantri::Lulus->value)->firstOrFail()->kelas_id;
            $this->jalankan(SimpanNilaiUjianPraktik::class, ['kelas_id' => $kelas, 'nilai' => $komponen->map(fn (int $id, int $i): array => [
                'santri_id' => $s->id, 'komponen_id' => $id, 'nilai' => min(98, self::LULUSAN[$s->nis][4] + $i * 3 % 7 - 2), 'catatan' => $i === 0 ? 'Praktik mengajar di kelas 2 (contoh).' : null,
            ])->all()]);
        }
    }

    private function transkrip(): void
    {
        foreach (Santri::query()->withoutGlobalScopes()->whereIn('nis', array_keys(self::LULUSAN))->orderBy('nis')->get() as $s) {
            $biasa = self::LULUSAN[$s->nis][3] === ProgramTmi::Biasa;

            foreach (['TMI' => null, ...($biasa ? ['SMP' => '2023-06-10'] : []), 'SMK' => null] as $kode => $lulus) {
                $unit = $this->unit($kode);
                $jalur = $kode === 'TMI' ? TipeRombel::PondokTmi : TipeRombel::Formal;

                if (Transkrip::query()->withoutGlobalScopes()->where('santri_id', $s->id)->where('unit_id', $unit->id)->doesntExist()) {
                    $this->jalankan(TerbitkanTranskrip::class, ['santri_id' => $s->id, 'unit_id' => $unit->id, 'jalur' => $jalur->value, 'tanggal_lulus' => $lulus ?? self::LULUS]);
                }
            }
        }
    }

    /** Ornamen contoh dipasang sebagai ornamen lembaga demo, lewat jalur unggah yang sama dengan pengguna. */
    private function pengaturan(): void
    {
        $tmi = $this->unit('TMI');

        if (PengaturanIjazah::untukUnit($tmi->id)->ornamen_path !== null) {
            return;
        }

        $unggah = OrnamenIjazah::UNGGAHAN.'/demo-ornamen.jpg';
        Storage::disk('local')->put($unggah, (string) file_get_contents(resource_path('images/ijazah/ornamen-contoh.jpg')));
        $this->jalankan(SimpanPengaturanIjazah::class, [
            'unit_id' => $tmi->id, 'ornamen_unggah' => $unggah, 'nomor_sk' => '04/SKL/PP-DN/VI/2026', 'nspp' => '510035020001', 'nama_arab' => 'معهد دار النقط الإسلامي',
            'lokasi_arab' => 'ملارك بونوروغو جاوى الشرقية', 'kota_arab' => 'بونوروغو', 'kode_serial' => 'PPDN/04/RG',
            'direktur_nama' => 'كياهي الحاج أحمد فوزي', 'kepala_nama' => 'الأستاذ محمد رضوان', 'wajib_nihai' => true, 'wajib_praktik' => true,
        ]);
    }

    private function pengajuan(): void
    {
        $tmi = $this->unit('TMI');
        $santri = Santri::query()->withoutGlobalScopes()->whereIn('nis', array_keys(self::LULUSAN))->get()->keyBy('nis');

        foreach (array_keys(self::LULUSAN) as $i => $nis) {
            $s = $santri[$nis];

            if (IjazahPengajuan::query()->withoutGlobalScopes()->where('santri_id', $s->id)->exists()) {
                continue;
            }

            if ($i >= 2) {
                $this->tunggakan($s, $tmi, $i === 2 ? ['2026-05', '2026-06'] : ['2026-06']);
            }

            $id = $this->jalankan(AjukanIjazah::class, ['santri_id' => $s->id, 'catatan' => 'Data demo.'])->data['pengajuan_id'];

            if ($i === 3) {
                continue; // tertahan tunggakan, menunggu bendahara
            }

            if ($i === 2) {
                $this->jalankan(BeriDispensasiIjazah::class, ['pengajuan_id' => $id, 'syarat' => SyaratIjazah::Tunggakan->value, 'alasan' => 'Orang tua menyepakati cicilan tiga bulan dengan bendahara (contoh).']);
            }

            $this->jalankan(VerifikasiKeuanganIjazah::class, ['pengajuan_id' => $id]);

            if ($i < 2) {
                $this->jalankan(VerifikasiAkademikIjazah::class, ['pengajuan_id' => $id, 'nama_ayah_arab' => self::LULUSAN[$nis][6], 'tempat_lahir_arab' => self::LULUSAN[$nis][8]]);
            }

            if ($i === 0) {
                $this->jalankan(SetujuiTerbitkanIjazah::class, ['pengajuan_id' => $id]);
            }
        }
    }

    /**
     * Tagihan lewat Action resmi supaya jurnalnya seimbang. Penagihan hanya menerima santri aktif, jadi statusnya dipinjam sebentar.
     *
     * @param  list<string>  $periode
     */
    private function tunggakan(Santri $s, Unit $tmi, array $periode): void
    {
        $spp = TagihanJenis::query()->withoutGlobalScopes()->where('unit_id', $tmi->id)->where('kode', 'SPP')->firstOrFail();
        $s->forceFill(['status' => StatusSantri::Aktif])->save();

        foreach ($periode as $p) {
            $this->jalankan(TerbitkanTagihanMassal::class, ['unit_id' => $tmi->id, 'tagihan_jenis_id' => $spp->id, 'periode' => $p, 'santri_ids' => [$s->id]]);
        }

        $s->forceFill(['status' => StatusSantri::Lulus])->save();
    }

    private function alumni(): void
    {
        $this->jalankan(KonversiAlumni::class, ['santri_ids' => Santri::query()->withoutGlobalScopes()->whereIn('nis', array_keys(self::LULUSAN))->pluck('id')->all()]);

        if (Alumni::query()->where('no_induk', '0001')->doesntExist()) {
            $akun = User::query()->where('email', 'alumni@nuqth.test')->first();
            $tmi = $this->unit('TMI');

            foreach ([
                ['Ahmad Zaki', 2004, 'bekerja', 'Kementerian Agama', 'Surabaya'], ['Syamsul Arifin', 2004, 'mengabdi', 'Pondok cabang', 'Ngawi'], ['Imam Ghazali', 2004, 'wirausaha', 'Percetakan kitab', 'Kediri'],
                ['Nur Kholis', 2005, 'bekerja', 'MA Al-Ikhlas', 'Madiun'], ['Lukman Hakim', 2005, 'wirausaha', 'Konveksi seragam', 'Solo'], ['Siti Maryam', 2010, 'mengabdi', 'TPQ An-Nur', 'Ponorogo'],
                ['Hilyah Aulia', 2010, 'bekerja', 'RSUD dr. Harjono', 'Ponorogo'], ['Fathur Rahman', 2015, 'kuliah', 'Universitas Islam Madinah', 'Madinah'],
            ] as $i => [$nama, $lulus, $kegiatan, $instansi, $kota]) {
                $id = $this->jalankan(SimpanAlumni::class, [
                    'nama' => $nama, 'angkatan' => $lulus, 'angkatan_ke' => $lulus - 2003, 'nama_angkatan' => [2004 => 'Al-Fatih', 2005 => 'Ibnu Sina', 2010 => 'Az-Zahra', 2015 => 'Badar'][$lulus],
                    'no_induk' => sprintf('%04d', $i + 1), 'unit_id' => $tmi->id, 'tahun_masuk' => $lulus - 6, 'jenis_kelamin' => in_array($i, [5, 6], true) ? 'P' : 'L',
                    'kegiatan' => $kegiatan, 'instansi' => $instansi, 'kota' => $kota, ...($i === 0 && $akun !== null ? ['user_id' => $akun->id, 'email' => $akun->email] : []),
                ])->data['id'];

                if ($i === 0) {
                    $this->alumniPertama($id);
                }
            }
        }

        // Alumni demo fase lama belum punya nomor angkatan; angkatan pertama lulus 2004.
        Alumni::query()->whereNull('angkatan_ke')->update(['angkatan_ke' => DB::raw('angkatan - 2003')]);
    }

    /** Alumni Angkatan 1 tanpa santri_id: scan TMI, ijazah umum terverifikasi, dan riwayat tracer. */
    private function alumniPertama(int $id): void
    {
        $scan = function (string $judul): string {
            $path = BerkasPrivat::FOLDER.'/demo-'.Str::slug($judul).'.pdf';
            Storage::disk('local')->put($path, Pdf::loadHTML('<h1 style="font-family: sans-serif; text-align: center; margin-top: 90mm">CONTOH SCAN<br>'.e($judul).'</h1>')->setPaper('a4')->output());

            return $path;
        };

        $this->jalankan(SimpanBerkasAlumni::class, ['alumni_id' => $id, 'jenis' => 'ijazah', 'judul' => 'Ijazah TMI 2004', 'berkas_path' => $scan('Ijazah TMI 2004'), 'nama_asli' => 'ijazah-tmi-2004.pdf']);
        $this->jalankan(SimpanBerkasAlumni::class, ['alumni_id' => $id, 'jenis' => 'transkrip', 'judul' => 'Transkrip TMI 2004', 'berkas_path' => $scan('Transkrip TMI 2004'), 'nama_asli' => 'transkrip-tmi-2004.pdf']);
        $umum = ['serial_no' => 'DN-05/D-SMP/2001/0147', 'tanggal_lulus' => '2001-06-16'];
        $ijazah = $this->jalankan(ArsipkanIjazahUmum::class, ['alumni_id' => $id, 'unit_id' => $this->unit('SMP')->id, ...$umum, 'berkas_path' => $scan('Ijazah SMP 2001'), 'nama_asli' => 'ijazah-smp-2001.pdf'])->data['ijazah_id'];
        $this->jalankan(VerifikasiIjazahUmum::class, ['ijazah_id' => $ijazah, ...$umum]);

        foreach ([['kuliah', 'IAIN Sunan Ampel', 'Pendidikan Bahasa Arab', '2004-09-01', '2008-08-30'], ['bekerja', 'Kementerian Agama', 'Penyuluh agama', '2009-01-05', null]] as [$k, $instansi, $bidang, $mulai, $selesai]) {
            $this->jalankan(SimpanRiwayatTracer::class, ['alumni_id' => $id, 'kegiatan' => $k, 'instansi' => $instansi, 'bidang' => $bidang, 'kota' => 'Surabaya', 'mulai' => $mulai, 'selesai' => $selesai]);
        }
    }

    private function unit(string $kode): Unit
    {
        return Unit::query()->withoutGlobalScopes()->where('kode', $kode)->firstOrFail();
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input): ActionResult
    {
        $hasil = $this->runner->run(app($action), Actor::system(), $input);

        return $hasil->isOk() ? $hasil : throw new RuntimeException("Demo12d2Seeder: {$action} gagal — {$hasil->message}");
    }
}
