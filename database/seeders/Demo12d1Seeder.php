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
use App\Actions\Sistem\UbahPengaturan;
use App\Actions\Verifikasi\CabutVerifikasiDokumen;
use App\Actions\Verifikasi\TerbitkanVerifikasiDokumen;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\HubunganWali;
use App\Enums\JenisKelamin;
use App\Enums\ProfilJam;
use App\Enums\Semester;
use App\Enums\TipeRombel;
use App\Models\DokumenVerifikasi;
use App\Models\Ekskul;
use App\Models\EkskulAnggota;
use App\Models\Kelas;
use App\Models\MapelKelas;
use App\Models\Nilai;
use App\Models\Pegawai;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Models\Wali;
use App\Queries\Akademik\DataRapor;
use App\Queries\Akademik\LembarNilai;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Data demo Tahap 12D-1: identitas unit (rapor formal), program/konsentrasi SMK, nilai + rapor terbit rombel Pondok 3A
 * (kepribadian, catatan AR/EN) dan formal 11A (capaian, kokurikuler, PKL), riwayat semester beku agar tren & EWS
 * merah/kuning/hijau hidup, ASTS terbit 1A, serta dokumen verifikasi SAH/DIGANTI/DICABUT. Lewat Action; idempoten.
 * lengkapi() (D-177) hanya mengisi yang masih kosong, jadi aman dijalankan ulang di DB demo yang sudah terisi.
 */
class Demo12d1Seeder extends Seeder
{
    /** Selisih rata-rata semester lalu per pola santri (i % 5): +10/+7 = turun (EWS), negatif = naik. */
    private const SELISIH = [-2.0, -3.0, -1.0, 7.0, 10.0];

    /** Dasar nilai per pola santri; pola 4 sengaja di bawah KKM. */
    private const DASAR = [88, 82, 77, 74, 58];

    /** Alamat contoh bawaan versi pertama seeder; penanda bahwa identitas unit belum diubah pengguna. */
    private const IDENTITAS_LAMA = ['kode_pos' => '68100', 'desa' => 'Sumbersari', 'kecamatan' => 'Sumbersari', 'kabupaten' => 'Jember', 'telepon' => '(0331) 000000'];

    private const IDENTITAS = ['kode_pos' => '63472', 'desa' => 'Gontor', 'kecamatan' => 'Mlarak', 'kabupaten' => 'Ponorogo', 'telepon' => '(0352) 000000'];

    private const NAMA_ARAB = [
        'Abdullah' => 'عبد الله', 'Ahmad' => 'أحمد', 'Akbar' => 'أكبر', 'Bilal' => 'بلال', 'Fatimah' => 'فاطمة', 'Hafizah' => 'حافظة',
        'Hamzah' => 'حمزة', 'Hana' => 'هناء', 'Husain' => 'حسين', 'Kayla' => 'كيلا', 'Naufal' => 'نوفل', 'Naura' => 'نورة',
        'Nurul' => 'نور', 'Qonita' => 'قانتة', 'Rizki' => 'رزقي', 'Salsabila' => 'سلسبيلا', 'Syifa' => 'شفاء', 'Umar' => 'عمر',
        'Yusuf' => 'يوسف', 'Zahra' => 'زهراء', 'Hidayat' => 'هداية', 'Santoso' => 'سانتوسو', 'Syahputra' => 'شاهبوترا', 'Ardiansyah' => 'أرديانشاه',
        'Pratama' => 'براتاما', 'Rahman' => 'رحمن', 'Habibi' => 'حبيبي', 'Harahap' => 'هاراهاب', 'Setiawan' => 'ستياوان', 'Alfarizi' => 'الفارسي',
        'Gunawan' => 'غوناوان', 'Nugroho' => 'نوغروهو', 'Hakim' => 'حكيم', 'Prasetyo' => 'براستيو', 'Saputra' => 'سابوترا', 'Lubis' => 'لوبيس',
        'Mubarok' => 'مبارك', 'Wijaya' => 'ويجايا', 'Iskandar' => 'إسكندر', 'Kurniawan' => 'كورنياوان', 'Nasution' => 'ناسوتيون', 'Fauzan' => 'فوزان',
        'Hermawan' => 'هرماوان', 'Ramadhan' => 'رمضان', 'Firmansyah' => 'فيرمانشاه', 'Hamdani' => 'حمداني', 'Siregar' => 'سيريغار', 'Maulana' => 'مولانا',
        'Syahrir' => 'شهرير', 'Zulkarnain' => 'ذو القرنين', 'Shiddiq' => 'صديق', 'Basyir' => 'بشير', 'Munawwar' => 'منور', 'Abdurrahman' => 'عبد الرحمن',
        'Fadhil' => 'فاضل', 'Wahid' => 'واحد', 'Ridho' => 'رضا', 'Arkan' => 'أركان', 'Fikri' => 'فكري', 'Ghifari' => 'غفاري',
        'Hanif' => 'حنيف', 'Hilmi' => 'حلمي', 'Laila' => 'ليلى', 'Nadia' => 'نادية', 'Najwa' => 'نجوى', 'Rasyid' => 'رشيد',
        'Safira' => 'سفيرة', 'Taufiq' => 'توفيق', 'Zulfa' => 'زلفى', 'Ilham' => 'إلهام', 'Nur' => 'نور',
    ];

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;
        $baru = DokumenVerifikasi::query()->doesntExist();

        // Satu transaksi: kegagalan di tengah tidak meninggalkan nilai final setengah jadi.
        DB::transaction(function () use ($baru, $runner): void {
            if ($baru) {
                $this->identitas();
            }

            // Pelengkap dulu, baru dokumen ber-QR: kode yang terbit sudah memuat identitas lengkap.
            $this->lengkapi($runner);

            if ($baru) {
                $this->isi();
            }
        });
    }

    /** Pelengkap cetak rapor/KHS/analitik: hanya kolom kosong dan mapel yang belum punya nilai sama sekali. */
    public function lengkapi(ActionRunner $runner): void
    {
        $this->runner = $runner;
        $this->lengkapiLembaga();

        $intensif = $this->kelasAktif('TMI', '1 Int A');
        $umum = $this->kelasAktif('SMK', 'X TKJ 1');
        $sepuluh = $this->kelasAktif('SMK', '10A');

        foreach ([$intensif, $sepuluh, $this->kelasAktif('TMI', '1A')] as $kelas) {
            $this->lengkapiSantri($kelas);
        }

        $this->ekskul($intensif, 'Kaligrafi');
        $this->ekskul($sepuluh, 'Pramuka');
        $this->ekskul($this->kelasAktif('SMK', '11A'), 'Pramuka');

        // 1 Int A + rombel formalnya: nilai penuh, sengaja belum difinalkan agar alur finalisasi tetap bisa dicoba.
        $this->isiNilai($intensif);
        $this->isiNilai($umum);

        foreach ([[$intensif, true], [$sepuluh, false]] as [$kelas, $pondok]) {
            if (Rapor::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->where('semester', Semester::Ganjil->value)->doesntExist()) {
                $this->isianRapor($kelas, $pondok);
            }
        }

        // SMP: riwayat beku supaya tren & EWS merah hidup (kelas 7 dan 10 memang semester pertama di jenjangnya).
        foreach (['8A' => [['2025/2026', 7, '7A']], '9A' => [['2024/2025', 7, '7A'], ['2025/2026', 8, '8A']]] as $nama => $riwayat) {
            $kelas = $this->kelasAktif('SMP', $nama);
            $this->isiNilai($kelas, true);
            $this->riwayat($kelas, $riwayat);
        }
    }

    private function lengkapiLembaga(): void
    {
        if (blank(pengaturan('pondok.nama_arab'))) {
            $this->jalankan(UbahPengaturan::class, ['values' => ['pondok' => ['nama_arab' => 'معهد دار النقط الإسلامي']]]);
        }

        foreach (Unit::query()->get() as $unit) {
            // Alamat contoh lama (Jember) bertentangan dengan alamat pondok (Ponorogo); hanya diganti bila masih persis contoh.
            $identitas = $unit->identitas ?? [];
            $contoh = array_intersect_key($identitas, self::IDENTITAS_LAMA) == self::IDENTITAS_LAMA;
            $kepala = Pegawai::query()->withoutGlobalScopes()->whereNotNull('user_id')->where('unit_id', $unit->id)
                ->whereNotIn('id', Kelas::query()->withoutGlobalScopes()->whereNotNull('wali_kelas_id')->select('wali_kelas_id'))->orderBy('id')->first();

            $unit->update([
                'identitas' => $contoh ? [...$identitas, ...self::IDENTITAS] : $identitas,
                'npsn' => $unit->npsn ?: '20512344',
                'kepala_user_id' => $unit->kepala_user_id ?: $kepala?->user_id,
            ]);
        }

        PengaturanRapor::query()->withoutGlobalScopes()->whereNull('nama_inggris_lembaga')
            ->whereHas('unit', fn ($q) => $q->where('kode', 'TMI'))->update(['nama_inggris_lembaga' => "Darul Nuqth Islamic Teachers' Training College"]);
    }

    private function lengkapiSantri(Kelas $kelas): void
    {
        $ids = array_column(app(LembarNilai::class)->santri($kelas->id), 'id');

        foreach (Santri::query()->withoutGlobalScopes()->with('wali')->whereIn('id', $ids)->orderBy('id')->get() as $i => $s) {
            $isi = [
                'nama_arab' => self::namaArab($s->nama), 'desa' => 'Gontor', 'kecamatan' => 'Mlarak', 'kabupaten' => 'Ponorogo', 'provinsi' => 'Jawa Timur',
                'kode_pos' => '63472', 'anak_ke' => $i % 4 + 1, 'asal_sekolah' => $kelas->tingkat >= 10 ? 'SMP Negeri 1 Mlarak' : 'SD Negeri 1 Gontor',
            ];
            // Santri dari kabupaten lain tidak diberi desa/kecamatan/kode pos Ponorogo.
            if (! in_array($s->kabupaten, [null, '', 'Ponorogo'], true)) {
                unset($isi['desa'], $isi['kecamatan'], $isi['kode_pos']);
            }

            // Dua dari tiga santri berfoto, sisanya menampilkan bingkai kosong.
            if ($kelas->nama !== '1A' && $i % 3 !== 2) {
                $isi['foto'] = "foto/santri/demo-{$s->id}.jpg";
            }

            $kosong = array_filter($isi, fn (mixed $v, string $k): bool => $v !== null && blank($s->getAttribute($k)), ARRAY_FILTER_USE_BOTH);

            if (isset($kosong['foto'])) {
                Storage::disk('local')->put($kosong['foto'], self::gambarFoto($i, $s->jk === JenisKelamin::P));
            }

            $s->forceFill($kosong)->save();

            Wali::query()->whereKey($s->wali->modelKeys())->whereNull('alamat')->update(['alamat' => $s->alamat]);

            if (! $s->wali->contains(fn (Wali $w): bool => $w->hubungan === HubunganWali::Ayah)) {
                $kata = explode(' ', $s->nama);
                $ayah = Wali::query()->create(['nama' => 'Bapak '.end($kata), 'hubungan' => HubunganWali::Ayah, 'pekerjaan' => 'Wiraswasta', 'alamat' => $s->alamat]);
                $s->wali()->attach($ayah->id, ['hubungan' => HubunganWali::Ayah->value, 'is_utama' => false, 'boleh_terima_notif' => false]);
            }
        }
    }

    private function ekskul(Kelas $kelas, string $nama): void
    {
        $ekskul = Ekskul::query()->withoutGlobalScopes()->firstOrCreate(['unit_id' => $kelas->unit_id, 'nama' => $nama], ['bidang' => $nama === 'Pramuka' ? 'kepemimpinan' : 'seni', 'is_aktif' => true]);

        foreach (app(LembarNilai::class)->santri($kelas->id) as $i => $s) {
            EkskulAnggota::query()->withoutGlobalScopes()->firstOrCreate(
                ['ekskul_id' => $ekskul->id, 'santri_id' => $s['id'], 'tahun_ajaran_id' => $kelas->tahun_ajaran_id],
                ['nilai_ganjil' => ['A', 'B', 'B'][$i % 3], 'deskripsi' => ['Aktif dan memimpin regu latihan.', 'Hadir rutin dan bekerja sama dengan baik.', 'Rajin berlatih, perlu lebih percaya diri.'][$i % 3]],
            );
        }
    }

    /** Nama Arab dari kamus nama demo; null bila ada kata yang tidak dikenal (templat memakai nama Latin). */
    private static function namaArab(string $nama): ?string
    {
        $kata = array_map(fn (string $k): ?string => self::NAMA_ARAB[$k] ?? null, explode(' ', $nama));

        return in_array(null, $kata, true) ? null : implode(' ', $kata);
    }

    /** Pas foto contoh (siluet, bukan orang sungguhan) digambar dengan GD, sengaja bukan 3:4 agar potong tengah teruji. */
    private static function gambarFoto(int $i, bool $putri): string
    {
        $g = imagecreatetruecolor(480, 560);
        $w = fn (int $r, int $h, int $b): int => (int) imagecolorallocate($g, $r, $h, $b);
        imagefill($g, 0, 0, $i % 2 === 0 ? $w(178, 34, 40) : $w(30, 84, 160));
        [$kulit, $kain, $gelap] = [$w(226, 184, 150), $w(245, 245, 242), $w(28, 32, 30)];
        imagefilledellipse($g, 240, 590, 400, 380, $kain);

        if ($putri) {
            imagefilledellipse($g, 240, 260, 250, 310, $kain);
            imagefilledpolygon($g, [120, 300, 360, 300, 400, 500, 80, 500], $kain);
        } else {
            imagefilledrectangle($g, 205, 340, 275, 430, $kulit);
        }

        imagefilledellipse($g, 240, 260, 180, 230, $kulit);

        if (! $putri) {
            imagefilledrectangle($g, 148, 130, 332, 205, $gelap);
        }

        foreach ([205, 275] as $x) {
            imagefilledellipse($g, $x, 255, 16, 12, $gelap);
        }

        imagesetthickness($g, 4);
        imagearc($g, 240, 300, 70, 40, 20, 160, $w(150, 80, 70));
        ob_start();
        imagejpeg($g, null, 85);

        return (string) ob_get_clean();
    }

    private function isi(): void
    {
        $pondok = $this->kelasAktif('TMI', '3A');
        $formal = $this->kelasAktif('SMK', '11A');

        // Wali kelas 3A & 11A: peran wali_kelas + sandi demo, agar analitik & rapor rombelnya bisa dicoba (akun tanpa wajib 2FA).
        foreach ([$pondok, $formal] as $kelas) {
            $akun = Pegawai::query()->withoutGlobalScopes()->find($kelas->wali_kelas_id)?->user;
            $akun?->assignRole('wali_kelas');
            $akun?->forceFill(['password' => (string) config('nuqth.demo.admin_password'), 'wajib_ganti_sandi' => false])->save();
        }

        foreach ([$pondok, $formal] as $kelas) {
            $this->isiNilai($kelas, true);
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
        $dasar = [...self::IDENTITAS, 'provinsi' => 'Jawa Timur', 'email' => 'info@nuqth.test', 'website' => 'https://nuqth.test'];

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

    /** Mapel yang sudah punya nilai dilewati, supaya nilai pengguna tidak pernah tertimpa. */
    private function isiNilai(Kelas $kelas, bool $final = false): void
    {
        foreach (MapelKelas::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->orderBy('id')->get()->values() as $m => $mk) {
            if (Nilai::query()->withoutGlobalScopes()->where('mapel_kelas_id', $mk->id)->where('semester', Semester::Ganjil->value)->exists()) {
                continue;
            }

            $lembar = app(LembarNilai::class)->untuk($mk, Semester::Ganjil);
            $entri = [];

            foreach ($lembar['baris'] as $i => $b) {
                foreach ($lembar['komponen'] as $c => $k) {
                    $entri[] = ['santri_id' => $b['santri_id'], 'komponen_nilai_id' => $k['id'], 'angka' => min(100, self::DASAR[$i % 5] + (($m * 7 + $c * 3 + $i) % 9) - 4)];
                }
            }

            if ($entri !== []) {
                $this->jalankan(SimpanNilai::class, ['mapel_kelas_id' => $mk->id, 'semester' => Semester::Ganjil->value, 'entri' => $entri]);

                if ($final) {
                    $this->jalankan(FinalkanNilai::class, ['mapel_kelas_id' => $mk->id, 'semester' => Semester::Ganjil->value]);
                }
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
                // Hanya kelas XI dan bukan pola nilai di bawah KKM; selebihnya memakai kalimat dari silabus.
                ...($kelas->tingkat > 10 && $i % 5 !== 4 ? ['capaian' => [(string) $mapel->first()?->mapel_id => 'Menunjukkan penguasaan yang baik dalam memahami konsep dan menerapkannya pada tugas proyek.']] : []),
                'kokurikuler' => [['judul' => 'Gaya Hidup Berkelanjutan', 'tema' => 'P5', 'deskripsi' => 'Merancang kampanye hemat energi di lingkungan sekolah.']],
                'pkl' => $kelas->tingkat > 10 && $i % 2 === 0 ? [['mitra' => 'PT Jaringan Nusantara', 'lokasi' => 'Ponorogo', 'bulan' => 3, 'keterangan' => 'Instalasi dan pemeliharaan jaringan LAN.']] : [],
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
