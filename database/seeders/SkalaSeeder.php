<?php

namespace Database\Seeders;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\Koperasi;
use App\Actions\Keuangan\SimpanJenisTagihan;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Models\PeriodeAkuntansi;
use App\Models\User;
use App\Support\Skala\PenjagaSkala;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data skala untuk uji performa (SPEC §15, D-245): 3.000 santri aktif ber-dua rombel, 300 pegawai, satu semester
 * absensi dan nilai, 12 bulan tagihan beserta pembayaran dan jurnalnya, dan ±20 ribu penjualan koperasi.
 * Dasarnya DemoSeeder (akun tiap peran, jadwal, outlet, rapor); sisanya disisipkan massal langsung ke tabel karena
 * lewat Action per baris butuh berjam-jam. Kebenaran jurnal dan subledger dibuktikan `PapanKendali`.
 * Hanya berjalan di `nuqth_bench` (PenjagaSkala). Deterministik.
 */
class SkalaSeeder extends Seeder
{
    public const SANTRI = 3000;

    public const PEGAWAI = 300;

    private const PER_KELAS = 32;

    private const HARI_KOPERASI = 90;

    private const BELANJA_PER_SANTRI = 8;

    private const PUTRA = ['Ahmad', 'Muhammad', 'Abdullah', 'Fajar', 'Rizki', 'Hasan', 'Ilham', 'Yusuf', 'Ibrahim', 'Umar', 'Hamzah', 'Zaid', 'Bilal'];

    private const PUTRI = ['Aisyah', 'Fatimah', 'Khadijah', 'Zahra', 'Nabila', 'Salsabila', 'Aulia', 'Hafizah', 'Maryam', 'Nurul', 'Syifa', 'Kayla', 'Alya'];

    private const KELUARGA = ['Pratama', 'Saputra', 'Hidayat', 'Ramadhan', 'Nugroho', 'Firmansyah', 'Kurniawan', 'Wijaya', 'Setiawan', 'Maulana', 'Rahman', 'Hakim', 'Fauzan', 'Iskandar', 'Mubarok', 'Santoso', 'Siregar'];

    /** @var array<string, int> unit per kode */
    private array $unit;

    /** @var array<int, int> tahun ajaran aktif per unit */
    private array $ta;

    private Carbon $hariIni;

    private string $sandi;

    public function run(ActionRunner $runner): void
    {
        PenjagaSkala::pastikan();

        if (DB::table('santri')->doesntExist()) {
            $this->call(DemoSeeder::class);
        }

        if (DB::table('santri')->where('status', 'aktif')->count() >= self::SANTRI) {
            $this->command?->info('Data skala sudah ada — dilewati.');

            return;
        }

        $this->hariIni = Carbon::today();
        $this->sandi = Hash::make((string) config('nuqth.demo.admin_password'));
        $this->unit = DB::table('units')->pluck('id', 'kode')->all();
        $this->ta = DB::table('tahun_ajaran')->where('is_aktif', true)->pluck('id', 'unit_id')->all();

        $kelasLama = (int) DB::table('kelas')->max('id');
        $santriLama = (int) DB::table('santri')->max('id');

        $this->langkah('Pegawai', fn () => $this->pegawai());
        $this->langkah('Kelas & jadwal', fn () => $this->kelas());
        $this->langkah('Santri & wali', fn () => $this->santri($kelasLama));
        $this->langkah('Absensi', fn () => $this->absensi($kelasLama));
        $this->langkah('Nilai', fn () => $this->nilai($kelasLama));

        // Data demo menutup buku bulan lalu; dibuka selama pengisian saja, lalu dikembalikan.
        $ditutup = DB::table('periode_akuntansi')->where('status', PeriodeAkuntansi::DITUTUP)->pluck('id');
        DB::table('periode_akuntansi')->whereIn('id', $ditutup)->update(['status' => PeriodeAkuntansi::TERBUKA]);

        try {
            $this->langkah('Tagihan & pembayaran', fn () => $this->tagihan($runner));
            $this->langkah('Koperasi', fn () => $this->koperasi($santriLama));
        } finally {
            DB::table('periode_akuntansi')->whereIn('id', $ditutup)->update(['status' => PeriodeAkuntansi::DITUTUP]);
        }

        // Tanpa statistik terbaru, rencana kueri MySQL (dan angka ukurnya) tidak bisa dipercaya.
        $this->langkah('Statistik tabel', fn () => DB::select('ANALYZE TABLE santri, wali, santri_wali, users, pegawai, kelas, kelas_santri, mapel_kelas, jadwal, absensi_harian, absensi_sesi, jurnal_mengajar, nilai, tagihan, pembayaran, pembayaran_alokasi, jurnal, jurnal_baris, penjualan, penjualan_item, stok_mutasi, saldo_santri_mutasi, topup_request'));
    }

    private function langkah(string $nama, callable $kerja): void
    {
        $mulai = microtime(true);
        $kerja();
        $this->command?->info(sprintf('%-22s %5.1f dtk', $nama, microtime(true) - $mulai));
    }

    /** @param  list<array<string, mixed>>  $baris */
    private function sisip(string $tabel, array $baris): void
    {
        foreach (array_chunk($baris, 500) as $potongan) {
            DB::table($tabel)->insert($potongan);
        }
    }

    private function nama(int $n, bool $putri): string
    {
        $depan = $putri ? self::PUTRI : self::PUTRA;

        return $depan[$n % count($depan)].' '.self::PUTRA[intdiv($n, 7) % count(self::PUTRA)].' '.self::KELUARGA[$n % count(self::KELUARGA)];
    }

    /**
     * Akun pengguna sekaligus perannya; mengembalikan id pertama.
     *
     * @param  list<string>  $nama
     */
    private function akun(string $peran, string $awalanEmail, array $nama): int
    {
        $awal = (int) DB::table('users')->max('id') + 1;
        $peranId = DB::table('roles')->where('name', $peran)->value('id');
        $users = $roles = [];

        foreach ($nama as $i => $n) {
            $users[] = ['id' => $awal + $i, 'name' => $n, 'email' => "{$awalanEmail}{$i}@skala.test", 'password' => $this->sandi, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now()];
            $roles[] = ['role_id' => $peranId, 'model_type' => User::class, 'model_id' => $awal + $i];
        }

        $this->sisip('users', $users);
        $this->sisip('model_has_roles', $roles);

        return $awal;
    }

    private function pegawai(): void
    {
        $jumlah = self::PEGAWAI - DB::table('pegawai')->count();
        $nama = array_map(fn (int $i): string => 'Ust. '.$this->nama($i * 3, false), range(0, $jumlah - 1));
        $user = $this->akun('ustadz', 'ustadz', $nama);
        $unit = array_values($this->unit);
        $pegawai = $anggota = [];

        for ($i = 0; $i < $jumlah; $i++) {
            $u = $unit[$i % count($unit)];
            $pegawai[] = ['user_id' => $user + $i, 'unit_id' => $u, 'niy' => sprintf('SKL%05d', $i + 1), 'jenis' => $i % 6 === 5 ? 'tendik' : 'ustadz', 'status_kepegawaian' => 'tetap', 'jk' => 'L', 'created_at' => now(), 'updated_at' => now()];
            $anggota[] = ['unit_id' => $u, 'user_id' => $user + $i, 'created_at' => now(), 'updated_at' => now()];
        }

        $this->sisip('pegawai', $pegawai);
        $this->sisip('unit_user', $anggota);
    }

    /** Rombel pondok (sore & malam) dan rombel formal pasangannya (pagi), masing-masing 8 mapel dan 24 jam sepekan. */
    private function kelas(): void
    {
        $pasang = (int) ceil((self::SANTRI - DB::table('santri')->where('status', 'aktif')->count()) / self::PER_KELAS);
        $ustadz = DB::table('pegawai')->where('jenis', 'ustadz')->orderBy('id')->pluck('id')->all();
        $kelas = $mapelKelas = $jadwal = [];
        $id = (int) DB::table('kelas')->max('id');
        $mkId = (int) DB::table('mapel_kelas')->max('id');

        foreach (['pondok_tmi', 'formal'] as $jalur) {
            for ($k = 0; $k < $pasang; $k++) {
                $kode = $jalur === 'pondok_tmi' ? 'TMI' : ($k % 2 === 0 ? 'SMP' : 'SMK');
                $unit = $this->unit[$kode];
                $tingkat = ['TMI' => 1 + $k % 6, 'SMP' => 7 + intdiv($k, 2) % 3, 'SMK' => 10 + intdiv($k, 2) % 3][$kode];
                $kelas[] = ['id' => ++$id, 'unit_id' => $unit, 'tahun_ajaran_id' => $this->ta[$unit], 'tingkat' => $tingkat, 'nama' => sprintf('%d S%02d', $tingkat, $k + 1),
                    'tipe_rombel' => $jalur, 'wali_kelas_id' => $ustadz[$id % count($ustadz)], 'profil_jam' => $jalur === 'formal' ? 'pagi' : 'sore', 'kapasitas' => 36, 'created_at' => now(), 'updated_at' => now()];
                $mapel = DB::table('mapel')->where('unit_id', $unit)->where('is_kokurikuler', false)->whereNull('deleted_at')->orderBy('id')->limit(8)->pluck('id')->all();
                $jam = DB::table('jam_pelajaran')->where('unit_id', $unit)->whereIn('profil', $jalur === 'formal' ? ['pagi'] : ['sore', 'malam'])->where('is_istirahat', false)->orderBy('mulai')->limit(4)->pluck('id')->all();

                foreach ($mapel as $m => $mapelId) {
                    // shortcut: pengampu digilir tanpa cek bentrok jam; pakai Action jadwal bila data ini dipakai menguji radar bentrok.
                    $mapelKelas[] = ['id' => $mkId + $m + 1, 'kelas_id' => $id, 'mapel_id' => $mapelId, 'pegawai_id' => $ustadz[($id * 3 + $m) % count($ustadz)], 'jam_per_minggu' => 3, 'created_at' => now(), 'updated_at' => now()];
                }

                foreach ([6, 7, 1, 2, 3, 4] as $h => $hari) {
                    foreach ($jam as $j => $jamId) {
                        $jadwal[] = ['kelas_id' => $id, 'mapel_kelas_id' => $mkId + 1 + ($h * 4 + $j) % count($mapel), 'hari' => $hari, 'jam_pelajaran_id' => $jamId, 'created_at' => now(), 'updated_at' => now()];
                    }
                }

                $mkId += count($mapel);
            }
        }

        $this->sisip('kelas', $kelas);
        $this->sisip('mapel_kelas', $mapelKelas);
        $this->sisip('jadwal', $jadwal);
    }

    private function santri(int $kelasLama): void
    {
        $jumlah = self::SANTRI - DB::table('santri')->where('status', 'aktif')->count();
        $pondok = DB::table('kelas')->where('id', '>', $kelasLama)->where('tipe_rombel', 'pondok_tmi')->orderBy('id')->pluck('id')->all();
        $formal = DB::table('kelas')->where('id', '>', $kelasLama)->where('tipe_rombel', 'formal')->orderBy('id')->get(['id', 'tahun_ajaran_id'])->all();
        $awal = (int) DB::table('santri')->max('id') + 1;
        $waliAwal = (int) DB::table('wali')->max('id') + 1;
        $namaWali = array_map(fn (int $i): string => $this->nama($i * 5 + 2, false), range(0, $jumlah - 1));
        $user = $this->akun('wali_santri', 'wali', $namaWali);
        $unit = $this->unit['TMI'];
        $santri = $wali = $hubungan = $anggota = [];
        $waktu = ['created_at' => now(), 'updated_at' => now()];

        for ($i = 0; $i < $jumlah; $i++) {
            $k = intdiv($i, self::PER_KELAS);
            $putri = $k % 2 === 1;
            $santri[] = ['id' => $awal + $i, 'uuid' => (string) Str::uuid(), 'unit_id' => $unit, 'nis' => sprintf('S26%05d', $i + 1), 'nisn' => sprintf('09%08d', $i + 1), 'nama' => $this->nama($i, $putri),
                'jk' => $putri ? 'P' : 'L', 'tempat_lahir' => 'Ponorogo', 'tanggal_lahir' => sprintf('2012-%02d-%02d', 1 + $i % 12, 1 + $i % 28), 'kabupaten' => 'Ponorogo', 'provinsi' => 'Jawa Timur',
                'status' => 'aktif', 'tanggal_masuk' => '2026-07-13', 'kelas_id' => $pondok[$k], 'kode_unik_bayar' => 1 + $i % 99, ...$waktu];
            $wali[] = ['id' => $waliAwal + $i, 'user_id' => $user + $i, 'nama' => $namaWali[$i], 'hubungan' => 'ayah', 'phone' => sprintf('+62812%08d', 50_000_000 + $i), 'pekerjaan' => 'Wiraswasta', ...$waktu];
            $hubungan[] = ['santri_id' => $awal + $i, 'wali_id' => $waliAwal + $i, 'hubungan' => 'ayah', 'is_utama' => true, 'boleh_terima_notif' => true, ...$waktu];
            $anggota[] = ['kelas_id' => $pondok[$k], 'santri_id' => $awal + $i, 'tahun_ajaran_id' => $this->ta[$unit], 'tipe_rombel' => 'pondok_tmi', 'status' => 'aktif', 'mulai' => '2026-07-13', ...$waktu];
            $anggota[] = ['kelas_id' => $formal[$k]->id, 'santri_id' => $awal + $i, 'tahun_ajaran_id' => $formal[$k]->tahun_ajaran_id, 'tipe_rombel' => 'formal', 'status' => 'aktif', 'mulai' => '2026-07-13', ...$waktu];
        }

        $this->sisip('santri', $santri);
        $this->sisip('wali', $wali);
        $this->sisip('santri_wali', $hubungan);
        $this->sisip('kelas_santri', $anggota);
    }

    /** Harian: satu semester untuk semua santri. Per sesi dan jurnal mengajar: 30 hari efektif terakhir untuk rombel baru. */
    private function absensi(int $kelasLama): void
    {
        $mulai = Carbon::parse(DB::table('tahun_ajaran')->where('id', $this->ta[$this->unit['TMI']])->value('mulai'))->max($this->hariIni->copy()->subMonths(6));
        $hari = collect($mulai->daysUntil($this->hariIni)->toArray())->reject(fn ($d): bool => $d->isFriday())->values();
        $status = fn (string $kunci): string => "ELT(1 + (CRC32({$kunci}) % 100 >= 94) + (CRC32({$kunci}) % 100 >= 96) + (CRC32({$kunci}) % 100 >= 98), 'hadir', 'sakit', 'izin', 'alpa')";

        foreach ($hari as $d) {
            // IGNORE: santri demo sudah punya sebagian harinya.
            DB::insert("INSERT IGNORE INTO absensi_harian (unit_id, kelas_id, santri_id, tanggal, status, metode, kanal, created_at, updated_at)
                SELECT unit_id, kelas_id, id, ?, {$status("CONCAT(id, '|', ?)")}, 'manual', 'system', NOW(), NOW() FROM santri WHERE status = 'aktif' AND kelas_id IS NOT NULL",
                array_fill(0, 4, $d->toDateString()));
        }

        foreach ($hari->take(-30) as $d) {
            $tanggal = $d->toDateString();
            DB::insert("INSERT INTO absensi_sesi (jadwal_id, kelas_id, santri_id, tanggal, status, metode, kanal, created_at, updated_at)
                SELECT j.id, j.kelas_id, ks.santri_id, ?, {$status("CONCAT(ks.santri_id, '|', ?)")}, 'manual', 'system', NOW(), NOW()
                FROM jadwal j JOIN kelas_santri ks ON ks.kelas_id = j.kelas_id AND ks.status = 'aktif' WHERE j.kelas_id > ? AND j.hari = ?",
                [...array_fill(0, 4, $tanggal), $kelasLama, $d->dayOfWeekIso]);
            DB::insert("INSERT INTO jurnal_mengajar (jadwal_id, kelas_id, tanggal, semester, pegawai_id, materi, kanal, created_at, updated_at)
                SELECT j.id, j.kelas_id, ?, 1, mk.pegawai_id, 'Materi pekan berjalan dan latihan', 'system', NOW(), NOW()
                FROM jadwal j JOIN mapel_kelas mk ON mk.id = j.mapel_kelas_id WHERE j.kelas_id > ? AND j.hari = ?", [$tanggal, $kelasLama, $d->dayOfWeekIso]);
        }
    }

    private function nilai(int $kelasLama): void
    {
        DB::insert('INSERT INTO nilai (santri_id, mapel_kelas_id, komponen_nilai_id, tahun_ajaran_id, semester, angka, dikunci, created_at, updated_at)
            SELECT ks.santri_id, mk.id, kn.id, k.tahun_ajaran_id, 1, 55 + CRC32(CONCAT(ks.santri_id, mk.id, kn.id)) % 45, 1, NOW(), NOW()
            FROM kelas k JOIN mapel_kelas mk ON mk.kelas_id = k.id JOIN kelas_santri ks ON ks.kelas_id = k.id AND ks.status = \'aktif\'
            JOIN komponen_nilai kn ON kn.unit_id = k.unit_id AND kn.berlaku_untuk IS NULL AND kn.deleted_at IS NULL WHERE k.id > ?', [$kelasLama]);
        DB::insert("INSERT INTO penilaian (mapel_kelas_id, tahun_ajaran_id, semester, status, kkm, bobot, difinalkan_pada, created_at, updated_at)
            SELECT mk.id, k.tahun_ajaran_id, 1, 'final', 70, (SELECT JSON_OBJECTAGG(kn.id, kn.bobot) FROM komponen_nilai kn WHERE kn.unit_id = k.unit_id AND kn.berlaku_untuk IS NULL AND kn.deleted_at IS NULL), NOW(), NOW(), NOW()
            FROM kelas k JOIN mapel_kelas mk ON mk.kelas_id = k.id WHERE k.id > ?", [$kelasLama]);
    }

    /** SPP 12 bulan untuk semua santri aktif (lewat Action penerbitan massal), lalu pembayaran dengan jurnalnya. */
    private function tagihan(ActionRunner $runner): void
    {
        $pendapatan = (int) DB::table('akun')->where('kode', '4101')->value('id');
        $batchLama = (int) DB::table('tagihan_batch')->max('id');

        foreach ($this->unit as $kode => $unitId) {
            $jenis = DB::table('tagihan_jenis')->where('unit_id', $unitId)->where('kategori', 'spp')->value('id')
                ?? $this->jalankan($runner, SimpanJenisTagihan::class, ['unit_id' => $unitId, 'kode' => "SPP-{$kode}", 'nama' => "SPP {$kode}", 'kategori' => 'spp', 'akun_pendapatan_id' => $pendapatan,
                    'dana' => 'tanpa_pembatasan', 'nominal_bawaan' => 750_000, 'periodik' => 'bulanan', 'jatuh_tempo_hari' => 10, 'is_aktif' => true])['id'];

            for ($b = 11; $b >= 0; $b--) {
                $bulan = $this->hariIni->copy()->startOfMonth()->subMonths($b);
                $sudah = DB::table('tagihan')->where('tagihan_jenis_id', $jenis)->where('periode', $bulan->format('Y-m'))->where('status', '<>', 'batal')->pluck('santri_id');

                if (DB::table('santri')->where('unit_id', $unitId)->where('status', 'aktif')->whereNotIn('id', $sudah)->exists()) {
                    $this->jalankan($runner, TerbitkanTagihanMassal::class, ['unit_id' => $unitId, 'tagihan_jenis_id' => $jenis, 'periode' => $bulan->format('Y-m'), 'tanggal' => $bulan->toDateString()]);
                }
            }
        }

        // Dibuat hari ini, tetapi mewakili bulan lama: tanpa ini Papan Kendali membacanya sebagai posting setelah tutup buku.
        DB::update('UPDATE jurnal j JOIN tagihan_batch b ON b.jurnal_id = j.id SET j.created_at = j.tanggal, j.updated_at = j.tanggal WHERE b.id > ?', [$batchLama]);

        $peta = PetaAkun::muat();
        $this->tahap('skala_bayar', "SELECT ROW_NUMBER() OVER (ORDER BY t.periode, t.id) AS rn, t.id AS tagihan_id, t.santri_id, t.unit_id, s.nama,
                LEAST(DATE_ADD(t.tanggal, INTERVAL t.santri_id % 25 DAY), CURDATE()) AS tanggal, IF(t.santri_id % 3 = 0, 'tunai', 'transfer') AS metode,
                IF((t.santri_id * 7 + MONTH(t.tanggal)) % 20 = 0, 400000, t.jumlah) AS jumlah
            FROM tagihan t JOIN santri s ON s.id = t.santri_id
            WHERE t.tagihan_batch_id > {$batchLama} AND t.terbayar = 0 AND t.diskon = 0
                AND (t.santri_id * 7 + MONTH(t.tanggal)) % 20 < IF(t.tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01'), 13, 18)");

        $p = (int) DB::table('pembayaran')->max('id');
        $j = (int) DB::table('jurnal')->max('id');
        $kas = "IF(b.metode = 'tunai', {$peta->id(PetaAkun::KAS_TUNAI)}, {$peta->id(PetaAkun::BANK_UTAMA)})";
        DB::insert("INSERT INTO jurnal (id, nomor, tanggal, keterangan, sumber, sumber_type, sumber_id, unit_id, status, total, kanal, created_at, updated_at)
            SELECT {$j} + rn, CONCAT('SKLB-', LPAD(rn, 7, '0')), tanggal, CONCAT('Pembayaran SPP — ', nama), 'pembayaran', 'pembayaran', {$p} + rn, unit_id, 'posted', jumlah, 'system', tanggal, tanggal FROM skala_bayar");
        DB::insert("INSERT INTO jurnal_baris (jurnal_id, akun_id, debit, kredit, unit_id, dana, keterangan, santri_id, urutan)
            SELECT {$j} + b.rn, IF(u.n = 1, {$kas}, {$peta->id(PetaAkun::PIUTANG_SANTRI)}), IF(u.n = 1, b.jumlah, 0), IF(u.n = 2, b.jumlah, 0), b.unit_id, 'tanpa_pembatasan', 'Pembayaran SPP', b.santri_id, u.n
            FROM skala_bayar b CROSS JOIN (SELECT 1 AS n UNION ALL SELECT 2) u ORDER BY b.rn, u.n");
        DB::insert("INSERT INTO pembayaran (id, nomor, unit_id, santri_id, tanggal, metode, akun_kas_id, jumlah, jumlah_diterima, penyetor, status, jurnal_id, created_at, updated_at)
            SELECT {$p} + b.rn, CONCAT('SKLK-', LPAD(b.rn, 7, '0')), b.unit_id, b.santri_id, b.tanggal, b.metode, {$kas}, b.jumlah, b.jumlah, CONCAT('Wali ', b.nama), 'diterima', {$j} + b.rn, b.tanggal, b.tanggal FROM skala_bayar b");
        DB::insert("INSERT INTO pembayaran_alokasi (pembayaran_id, tagihan_id, jumlah) SELECT {$p} + rn, tagihan_id, jumlah FROM skala_bayar");
        DB::update("UPDATE tagihan t JOIN skala_bayar b ON b.tagihan_id = t.id SET t.terbayar = b.jumlah, t.status = IF(b.jumlah = t.jumlah, 'lunas', 'sebagian')");
        DB::statement('DROP TEMPORARY TABLE skala_bayar');
    }

    /** Stok yang dibeli = yang terjual, sehingga baris `produk` (stok, nilai, harga pokok) tetap sama dengan akun 1301. */
    private function koperasi(int $santriLama): void
    {
        $outlet = DB::table('outlet')->where('tipe', 'barang')->orderBy('id')->first();
        $produk = DB::table('produk')->where('outlet_id', $outlet->id)->where('harga_pokok', '>', 0)->orderBy('id')->get()->all();
        $peta = PetaAkun::muat();
        $awal = $this->hariIni->copy()->subDays(self::HARI_KOPERASI)->toDateString();
        $n = implode(' UNION ALL ', array_map(fn (int $i): string => "SELECT {$i} AS n", range(1, self::BELANJA_PER_SANTRI)));
        $jenis = count($produk);
        $pilih = 'ELT(1 + (s.id + n.n + u.n) % '.$jenis.', '.implode(', ', array_column($produk, 'id')).')';

        $this->tahap('skala_jual', 'SELECT ROW_NUMBER() OVER (ORDER BY tanggal, santri_id, n) AS rn, x.* FROM (
            SELECT s.id AS santri_id, s.unit_id, n.n, DATE_SUB(CURDATE(), INTERVAL (s.id * 13 + n.n * 11) % '.self::HARI_KOPERASI." DAY) AS tanggal, IF(n.n <= 6, 'saldo', 'tunai') AS metode
            FROM santri s CROSS JOIN ({$n}) n WHERE s.id > {$santriLama}) x");
        $this->tahap('skala_item', 'SELECT jl.rn, u.n AS urut, p.id AS produk_id, p.nama, 1 + (jl.rn + u.n) % 2 AS qty, p.harga_jual, p.harga_pokok
            FROM skala_jual jl JOIN santri s ON s.id = jl.santri_id CROSS JOIN (SELECT 1 AS n UNION ALL SELECT 2) u JOIN produk p ON p.id = '.str_replace('n.n', 'jl.n', $pilih));
        $this->tahap('skala_total', 'SELECT rn, SUM(qty * harga_jual) AS total, SUM(qty * harga_pokok) AS hpp FROM skala_item GROUP BY rn');

        // Pembelian stok, satu per produk, sebelum penjualan pertama.
        foreach (DB::select('SELECT produk_id, SUM(qty) AS qty, SUM(qty * harga_pokok) AS nilai FROM skala_item GROUP BY produk_id') as $b) {
            $mutasi = DB::table('stok_mutasi')->insertGetId(['produk_id' => $b->produk_id, 'tanggal' => $awal, 'jenis' => 'pembelian', 'qty' => $b->qty, 'harga_pokok' => intdiv((int) $b->nilai, (int) $b->qty), 'nilai' => $b->nilai, 'keterangan' => 'Stok data skala', 'created_at' => $awal, 'updated_at' => $awal]);
            $jurnal = app(JurnalPoster::class)->posting(Koperasi::pembelianStok($peta, $awal, $outlet->unit_id, $peta->id(PetaAkun::BANK_UTAMA), (int) $b->nilai, 'Pembelian stok data skala', $mutasi));
            DB::table('stok_mutasi')->where('id', $mutasi)->update(['jurnal_id' => $jurnal->id]);
            DB::table('jurnal')->where('id', $jurnal->id)->update(['created_at' => $awal, 'updated_at' => $awal]);
        }

        // Top-up sekali per santri, cukup untuk seluruh belanja bersaldo dan tersisa sedikit.
        $this->tahap('skala_topup', "SELECT ROW_NUMBER() OVER (ORDER BY jl.santri_id) AS rn, jl.santri_id, jl.unit_id, CEIL(SUM(t.total) / 50000) * 50000 + 50000 AS jumlah
            FROM skala_jual jl JOIN skala_total t ON t.rn = jl.rn WHERE jl.metode = 'saldo' GROUP BY jl.santri_id, jl.unit_id");
        $tu = (int) DB::table('topup_request')->max('id');
        $j = (int) DB::table('jurnal')->max('id');
        $utang = $peta->id(PetaAkun::UTANG_SALDO_SANTRI);
        DB::insert("INSERT INTO jurnal (id, nomor, tanggal, keterangan, sumber, sumber_type, sumber_id, unit_id, status, total, kanal, created_at, updated_at)
            SELECT {$j} + rn, CONCAT('SKLT-', LPAD(rn, 7, '0')), '{$awal}', 'Top-up saldo', 'koperasi', 'topup_request', {$tu} + rn, unit_id, 'posted', jumlah, 'system', '{$awal}', '{$awal}' FROM skala_topup");
        DB::insert("INSERT INTO jurnal_baris (jurnal_id, akun_id, debit, kredit, unit_id, dana, keterangan, santri_id, urutan)
            SELECT {$j} + t.rn, IF(u.n = 1, {$outlet->akun_kas_id}, {$utang}), IF(u.n = 1, t.jumlah, 0), IF(u.n = 2, t.jumlah, 0), t.unit_id, 'tanpa_pembatasan', 'Top-up saldo', t.santri_id, u.n
            FROM skala_topup t CROSS JOIN (SELECT 1 AS n UNION ALL SELECT 2) u ORDER BY t.rn, u.n");
        DB::insert("INSERT INTO topup_request (id, nomor, santri_id, unit_id, jumlah, metode, status, akun_kas_id, diverifikasi_pada, jurnal_id, created_at, updated_at)
            SELECT {$tu} + rn, CONCAT('SKLT-', LPAD(rn, 7, '0')), santri_id, unit_id, jumlah, 'tunai', 'diverifikasi', {$outlet->akun_kas_id}, '{$awal}', {$j} + rn, '{$awal}', '{$awal}' FROM skala_topup");
        DB::insert("INSERT INTO saldo_santri_mutasi (santri_id, unit_id, tanggal, jenis, jumlah, saldo_setelah, referensi_type, referensi_id, jurnal_id, created_at, updated_at)
            SELECT santri_id, unit_id, '{$awal}', 'topup', jumlah, jumlah, 'topup_request', {$tu} + rn, {$j} + rn, '{$awal}', '{$awal}' FROM skala_topup ORDER BY rn");

        // Penjualan: item, stok keluar, jurnal empat baris, dan mutasi saldo.
        $pj = (int) DB::table('penjualan')->max('id');
        $j = (int) DB::table('jurnal')->max('id');
        $kasir = DB::table('users')->where('email', 'kasir-koperasi@nuqth.test')->value('id') ?? 'NULL';
        DB::insert("INSERT INTO jurnal (id, nomor, tanggal, keterangan, sumber, sumber_type, sumber_id, unit_id, status, total, kanal, created_at, updated_at)
            SELECT {$j} + jl.rn, CONCAT('SKLP-', LPAD(jl.rn, 7, '0')), jl.tanggal, 'Penjualan koperasi', 'koperasi', 'penjualan', {$pj} + jl.rn, jl.unit_id, 'posted', t.total + t.hpp, 'system', jl.tanggal, jl.tanggal FROM skala_jual jl JOIN skala_total t ON t.rn = jl.rn");
        DB::insert("INSERT INTO jurnal_baris (jurnal_id, akun_id, debit, kredit, unit_id, dana, keterangan, santri_id, urutan)
            SELECT {$j} + jl.rn, ELT(u.n, IF(jl.metode = 'tunai', {$outlet->akun_kas_id}, {$utang}), {$peta->id(PetaAkun::HPP_KOPERASI)}, {$peta->id(PetaAkun::PENDAPATAN_KOPERASI)}, {$peta->id(PetaAkun::PERSEDIAAN)}),
                ELT(u.n, t.total, t.hpp, 0, 0), ELT(u.n, 0, 0, t.total, t.hpp), jl.unit_id, 'tanpa_pembatasan', 'Penjualan koperasi', jl.santri_id, u.n
            FROM skala_jual jl JOIN skala_total t ON t.rn = jl.rn CROSS JOIN (SELECT 1 AS n UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4) u ORDER BY jl.rn, u.n");
        DB::insert("INSERT INTO penjualan (id, nomor, outlet_id, santri_id, tanggal, metode, total, total_hpp, uang_diterima, status, kasir_id, jurnal_id, created_at, updated_at)
            SELECT {$pj} + jl.rn, CONCAT('SKLP-', LPAD(jl.rn, 7, '0')), {$outlet->id}, jl.santri_id, jl.tanggal, jl.metode, t.total, t.hpp, IF(jl.metode = 'tunai', t.total, 0), 'selesai', {$kasir}, {$j} + jl.rn, jl.tanggal, jl.tanggal
            FROM skala_jual jl JOIN skala_total t ON t.rn = jl.rn");
        DB::insert("INSERT INTO penjualan_item (penjualan_id, produk_id, nama, qty, harga, subtotal, hpp) SELECT {$pj} + rn, produk_id, nama, qty, harga_jual, qty * harga_jual, qty * harga_pokok FROM skala_item ORDER BY rn, urut");
        DB::insert("INSERT INTO stok_mutasi (produk_id, tanggal, jenis, qty, harga_pokok, nilai, referensi_type, referensi_id, created_at, updated_at)
            SELECT i.produk_id, jl.tanggal, 'penjualan', -CAST(i.qty AS SIGNED), i.harga_pokok, -CAST(i.qty * i.harga_pokok AS SIGNED), 'penjualan', {$pj} + i.rn, jl.tanggal, jl.tanggal FROM skala_item i JOIN skala_jual jl ON jl.rn = i.rn ORDER BY i.rn, i.urut");
        DB::insert("INSERT INTO saldo_santri_mutasi (santri_id, unit_id, tanggal, jenis, jumlah, saldo_setelah, referensi_type, referensi_id, jurnal_id, created_at, updated_at)
            SELECT jl.santri_id, jl.unit_id, jl.tanggal, 'belanja', -CAST(t.total AS SIGNED), CAST(tp.jumlah AS SIGNED) - CAST(SUM(t.total) OVER (PARTITION BY jl.santri_id ORDER BY jl.rn) AS SIGNED), 'penjualan', {$pj} + jl.rn, {$j} + jl.rn, jl.tanggal, jl.tanggal
            FROM skala_jual jl JOIN skala_total t ON t.rn = jl.rn JOIN skala_topup tp ON tp.santri_id = jl.santri_id WHERE jl.metode = 'saldo' ORDER BY jl.rn");

        DB::statement('DROP TEMPORARY TABLE skala_jual, skala_item, skala_total, skala_topup');
    }

    private function tahap(string $nama, string $kueri): void
    {
        DB::statement("CREATE TEMPORARY TABLE {$nama} (INDEX (rn)) AS {$kueri}");
    }

    /**
     * @param  class-string  $action
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function jalankan(ActionRunner $runner, string $action, array $input): array
    {
        $hasil = $runner->run(app($action), Actor::system(), $input);

        return $hasil->isOk() ? (array) $hasil->data : throw new RuntimeException("SkalaSeeder: {$action} gagal — {$hasil->message}");
    }
}
