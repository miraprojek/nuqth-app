<?php

namespace Database\Seeders;

use App\Actions\Asrama\BuatGedungAsrama;
use App\Actions\Asrama\BuatKamar;
use App\Actions\Asrama\CatatKejadianAsrama;
use App\Actions\Asrama\CatatPresensiAsrama;
use App\Actions\Asrama\TempatkanKamar;
use App\Actions\Bk\BukaKasusBk;
use App\Actions\Bk\CatatKonseling;
use App\Actions\Bk\CatatPelanggaran;
use App\Actions\Bk\CatatPrestasi;
use App\Actions\Bk\SimpanTesRiasec;
use App\Actions\Kepegawaian\BuatPegawai;
use App\Actions\Santri\Bsan\BukaSurveiRasaAman;
use App\Actions\Santri\Bsan\IsiSurveiRasaAman;
use App\Actions\Santri\Bsan\KirimLaporanPerundungan;
use App\Actions\Santri\Kesiswaan\AturAnggotaEkskul;
use App\Actions\Santri\Kesiswaan\BuatEkskul;
use App\Actions\Santri\Kesiswaan\CatatPresensiEkskul;
use App\Actions\Santri\Kesiswaan\IsiKebiasaanHarian;
use App\Actions\Santri\Kesiswaan\NilaiEkskul;
use App\Actions\Tahfidz\AturAnggotaHalaqah;
use App\Actions\Tahfidz\AturTargetTahfidz;
use App\Actions\Tahfidz\BuatHalaqah;
use App\Actions\Tahfidz\CatatSetoranHafalan;
use App\Actions\Tahfidz\CatatUjianTasmi;
use App\Actions\Uks\CatatImunisasi;
use App\Actions\Uks\CatatKunjunganUks;
use App\Actions\Uks\CatatPemeriksaanUks;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\Kebiasaan;
use App\Enums\StatusSantri;
use App\Models\Halaqah;
use App\Models\KategoriPoin;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\Unit;
use App\Models\User;
use App\Support\Pembinaan\Riasec;
use App\Support\Pembinaan\SurveiRasaAman;
use App\Support\Tahfidz\Mushaf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Data demo Fase 5 — Pembinaan (SPEC §6.7, §18), khusus unit TMI: halaqah + setoran ±3 bulan (ziyadah,
 * murajaah, tasmi') sehingga peta 30 juz terisi, target per kelas, asrama (gedung, kamar, musyrif, penghuni,
 * presensi 7 hari, kejadian), pelanggaran yang memicu Surat Panggilan Wali otomatis, prestasi, kasus BK,
 * konseling rahasia, RIASEC, UKS (2 kunjungan prioritas), pemeriksaan & imunisasi, jurnal 7 kebiasaan,
 * ekskul, survei rasa aman & laporan perundungan anonim. Semua lewat ActionRunner, deterministik & idempoten.
 */
class DemoPembinaanSeeder extends Seeder
{
    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        if (Halaqah::query()->withoutGlobalScopes(['unit', 'kelas'])->exists()) {
            $this->command?->info('Data pembinaan demo sudah ada — dilewati.');

            return;
        }

        $this->runner = $runner;
        $mulai = microtime(true);
        $unit = Unit::query()->where('kode', 'TMI')->first();

        if ($unit === null) {
            return;
        }

        $kelas = Kelas::query()->withoutGlobalScopes(['unit', 'kelas'])->where('unit_id', $unit->id)
            ->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))
            ->orderBy('tingkat')->orderBy('nama')->limit(2)->get();

        if ($kelas->count() < 2) {
            return;
        }

        /** @var Collection<int, Santri> $santri */
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereIn('kelas_id', $kelas->pluck('id'))
            ->where('status', StatusSantri::Aktif->value)->orderBy('kelas_id')->orderBy('nis')->get();

        $ustadz = $this->pegawai('ustadz@nuqth.test');
        $waliKelas = $this->pegawai('wali-kelas@nuqth.test');
        $musyrif = $this->musyrif($unit);

        $this->tahfidz($unit, $kelas, $santri, $ustadz, $waliKelas);
        $this->asrama($unit, $santri, $musyrif);
        $this->disiplin($santri);
        $this->uks($santri);
        $this->kesiswaan($unit, $kelas, $santri, $waliKelas);
        $this->bsan($unit, $kelas->first());

        $this->command?->info(sprintf('Data pembinaan demo dibuat dalam %.1f detik.', microtime(true) - $mulai));
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input, ?Actor $actor = null): ActionResult
    {
        $hasil = $this->runner->run(app($action), $actor ?? Actor::system(), $input);

        if (! $hasil->isOk()) {
            throw new RuntimeException("DemoPembinaanSeeder: {$action} gagal — {$hasil->message}");
        }

        return $hasil;
    }

    private function pegawai(string $email): ?Pegawai
    {
        $user = User::query()->where('email', $email)->first();

        return $user === null ? null : Pegawai::query()->withoutGlobalScopes(['unit', 'kelas'])->where('user_id', $user->id)->first();
    }

    /** Akun demo musyrif@ dijadikan pegawai TMI agar dapat ditugaskan ke kamar. */
    private function musyrif(Unit $unit): ?Pegawai
    {
        $user = User::query()->where('email', 'musyrif@nuqth.test')->first();

        if ($user === null) {
            return null;
        }

        if (! Pegawai::query()->withoutGlobalScopes(['unit', 'kelas'])->where('user_id', $user->id)->exists()) {
            $this->jalankan(BuatPegawai::class, [
                'user_id' => $user->id, 'unit_id' => $unit->id, 'jenis' => 'ustadz',
                'status_kepegawaian' => 'tetap', 'niy' => 'NIY-M001', 'jk' => 'L',
            ]);
        }

        return $this->pegawai('musyrif@nuqth.test');
    }

    /**
     * @param  Collection<int, Kelas>  $kelas
     * @param  Collection<int, Santri>  $santri
     */
    private function tahfidz(Unit $unit, Collection $kelas, Collection $santri, ?Pegawai $ustadz, ?Pegawai $waliKelas): void
    {
        $kelompok = $santri->chunk(intdiv($santri->count() + 1, 2))->values();
        $halaqah = [];

        foreach ($kelompok as $i => $anggota) {
            $id = (int) $this->jalankan(BuatHalaqah::class, [
                'unit_id' => $unit->id,
                'nama' => $i === 0 ? 'Halaqah Abu Bakar' : 'Halaqah Umar',
                'jenis' => 'tahfidz',
                'pembimbing_id' => ($i === 0 ? $ustadz : $waliKelas)?->id,
                'jadwal' => "Ba'da Subuh & Ba'da Maghrib",
                'tempat' => $i === 0 ? 'Masjid lantai 1' : 'Masjid lantai 2',
                'kapasitas' => 40,
            ])->data['id'];
            $this->jalankan(AturAnggotaHalaqah::class, ['halaqah_id' => $id, 'santri_ids' => $anggota->pluck('id')->values()->all()]);
            $halaqah[$id] = $anggota->values();
        }

        foreach ($kelas as $k) {
            $this->jalankan(AturTargetTahfidz::class, [
                'kelas_id' => $k->id, 'juz' => [30, 29], 'mulai' => today()->subMonths(3)->toDateString(),
                'target_selesai' => today()->addMonths(6)->toDateString(), 'keterangan' => 'Target tahun pertama: Juz 30 & 29.',
            ]);
        }

        // Posisi awal hafalan berbeda-beda: sebagian sudah hafal juz 30 & 1–3 (santri pindahan/takhassus).
        [$awal30] = Mushaf::rentangJuz(30);
        $posisi = [];

        foreach ($santri->values() as $n => $s) {
            $posisi[$s->id] = $awal30 + ($n % 7) * 40;

            if ($n % 9 === 0) {
                $this->hafalanLama($s, $halaqah, $n);
            }
        }

        // ±13 pekan setoran ziyadah (3× sepekan) + murajaah sepekan sekali.
        for ($hari = 90; $hari >= 1; $hari--) {
            $tanggal = today()->subDays($hari);

            if ($tanggal->isFriday()) {
                continue;
            }

            foreach ($halaqah as $id => $anggota) {
                $jenis = $tanggal->isSaturday() ? 'murajaah' : 'ziyadah';

                if ($jenis === 'ziyadah' && ! in_array($tanggal->dayOfWeek, [Carbon::SUNDAY, Carbon::TUESDAY, Carbon::THURSDAY], true)) {
                    continue;
                }

                $entri = [];

                foreach ($anggota as $n => $s) {
                    if (($hari + $n) % 6 === 0) {
                        continue; // berhalangan
                    }

                    $panjang = 4 + ($n % 5);
                    $mulai = $jenis === 'ziyadah' ? $posisi[$s->id] : max($awal30, $posisi[$s->id] - 30);
                    $akhir = min(Mushaf::JUMLAH_AYAT, $mulai + $panjang - 1);

                    if ($mulai > Mushaf::JUMLAH_AYAT || $akhir < $mulai) {
                        continue;
                    }

                    $kelancaran = 62 + (($hari * 7 + $n * 11) % 36);
                    [$sa, $aa] = Mushaf::posisi($mulai);
                    [$sb, $ab] = Mushaf::posisi($akhir);
                    $entri[] = [
                        'santri_id' => $s->id, 'surah_awal' => $sa, 'ayat_awal' => $aa, 'surah_akhir' => $sb, 'ayat_akhir' => $ab,
                        'nilai_kelancaran' => $kelancaran, 'nilai_tajwid' => min(100, $kelancaran + 3 - ($n % 6)),
                    ];

                    if ($jenis === 'ziyadah' && $kelancaran + 1 >= 70) {
                        $posisi[$s->id] = $akhir + 1;
                    }
                }

                if ($entri !== []) {
                    $this->jalankan(CatatSetoranHafalan::class, ['tanggal' => $tanggal->toDateString(), 'jenis' => $jenis, 'halaqah_id' => $id, 'entri' => $entri]);
                }
            }
        }

        $teladan = $santri->first();

        if ($teladan !== null) {
            $this->jalankan(CatatUjianTasmi::class, [
                'santri_id' => $teladan->id, 'juz' => 1, 'tanggal' => today()->subDays(20)->toDateString(),
                'nilai_kelancaran' => 90, 'nilai_tajwid' => 88, 'nilai_fashahah' => 92, 'catatan' => "Tasmi' 1 juz sekali duduk, lancar.",
            ]);
            $this->jalankan(CatatUjianTasmi::class, [
                'santri_id' => $teladan->id, 'juz' => 2, 'tanggal' => today()->subDays(6)->toDateString(),
                'nilai_kelancaran' => 72, 'nilai_tajwid' => 70, 'nilai_fashahah' => 75, 'catatan' => 'Perlu murajaah halaman 30–35.',
            ]);
        }
    }

    /**
     * Santri yang sudah hafal sebagian sebelum masuk: tasmi' massal per juz (lulus) di awal periode.
     *
     * @param  array<int, Collection<int, Santri>>  $halaqah
     */
    private function hafalanLama(Santri $s, array $halaqah, int $n): void
    {
        $halaqahId = collect($halaqah)->search(fn (Collection $anggota): bool => $anggota->contains('id', $s->id));
        $jumlahJuz = 1 + ($n % 4);
        $tanggal = today()->subDays(95)->toDateString();

        foreach ([30, ...range(1, $jumlahJuz)] as $juz) {
            [$awal, $akhir] = Mushaf::rentangJuz($juz);
            [$sa, $aa] = Mushaf::posisi($awal);
            [$sb, $ab] = Mushaf::posisi($akhir);
            $this->jalankan(CatatSetoranHafalan::class, [
                'tanggal' => $tanggal, 'jenis' => 'ziyadah', 'halaqah_id' => $halaqahId === false ? null : $halaqahId,
                'entri' => [[
                    'santri_id' => $s->id, 'surah_awal' => $sa, 'ayat_awal' => $aa, 'surah_akhir' => $sb, 'ayat_akhir' => $ab,
                    'nilai_kelancaran' => 85, 'nilai_tajwid' => 82, 'catatan' => 'Hafalan sebelum masuk pondok (diuji ulang).',
                ]],
            ]);
        }
    }

    /** @param  Collection<int, Santri>  $santri */
    private function asrama(Unit $unit, Collection $santri, ?Pegawai $musyrif): void
    {
        $gedung = (int) $this->jalankan(BuatGedungAsrama::class, ['unit_id' => $unit->id, 'nama' => 'Asrama Al-Fatih', 'jk' => 'L', 'keterangan' => 'Asrama putra kelas 1'])->data['id'];
        $putri = (int) $this->jalankan(BuatGedungAsrama::class, ['unit_id' => $unit->id, 'nama' => 'Asrama Khadijah', 'jk' => 'P', 'keterangan' => 'Asrama putri kelas 1'])->data['id'];

        foreach (['L' => $gedung, 'P' => $putri] as $jk => $gedungId) {
            $penghuni = $santri->filter(fn (Santri $s): bool => $s->jk->value === $jk)->values();
            $kamarNama = $jk === 'L' ? ['Abu Bakar 1', 'Abu Bakar 2', 'Utsman 1', 'Utsman 2'] : ['Aisyah 1', 'Aisyah 2', 'Fatimah 1', 'Fatimah 2'];

            foreach ($penghuni->chunk(12)->values() as $i => $isi) {
                if (! isset($kamarNama[$i])) {
                    break;
                }

                $kamarId = (int) $this->jalankan(BuatKamar::class, [
                    'asrama_gedung_id' => $gedungId, 'nama' => $kamarNama[$i], 'lantai' => (string) (1 + intdiv($i, 2)), 'kapasitas' => 14,
                    'musyrif_id' => $jk === 'L' && $i === 0 ? $musyrif?->id : null,
                ])->data['id'];
                $ids = $isi->pluck('id')->values()->all();
                $this->jalankan(TempatkanKamar::class, ['kamar_id' => $kamarId, 'santri_ids' => $ids, 'mulai' => today()->subMonths(4)->toDateString()]);

                for ($hari = 6; $hari >= 0; $hari--) {
                    foreach (['malam', 'subuh'] as $sesi) {
                        if ($hari === 0 && $sesi === 'malam') {
                            continue;
                        }

                        $this->jalankan(CatatPresensiAsrama::class, [
                            'kamar_id' => $kamarId, 'tanggal' => today()->subDays($hari)->toDateString(), 'sesi' => $sesi,
                            'entri' => array_map(fn (int $id, int $n): array => [
                                'santri_id' => $id,
                                'status' => match (true) {
                                    ($id + $hari) % 23 === 0 => 'alpa',
                                    ($id + $hari) % 17 === 0 => 'sakit',
                                    default => 'hadir',
                                },
                            ], $ids, array_keys($ids)),
                        ]);
                    }
                }

                if ($i === 0) {
                    $this->jalankan(CatatKejadianAsrama::class, [
                        'asrama_gedung_id' => $gedungId, 'kamar_id' => $kamarId, 'waktu' => now()->subDays(3)->setTime(22, 15)->toDateTimeString(),
                        'jenis' => $jk === 'L' ? 'kerusakan' : 'kesehatan', 'tingkat' => 'ringan',
                        'judul' => $jk === 'L' ? 'Kran kamar mandi bocor' : 'Penghuni demam malam hari',
                        'uraian' => $jk === 'L' ? 'Kran kamar mandi lantai 1 bocor, air menggenang.' : 'Satu penghuni demam, sudah diantar ke UKS.',
                        'santri_ids' => $jk === 'P' ? [$ids[0]] : [],
                        'tindakan' => $jk === 'L' ? 'Dilaporkan ke sarpras.' : 'Diantar ke UKS.',
                    ]);
                }
            }
        }
    }

    /** @param  Collection<int, Santri>  $santri */
    private function disiplin(Collection $santri): void
    {
        $kat = KategoriPoin::query()->withoutGlobalScopes(['unit', 'kelas'])->whereNull('unit_id')->pluck('id', 'kode');
        $s = $santri->values();
        $ringan = ['P-TLT', 'P-SRG', 'P-BHS', 'P-KBR'];

        // ±60 catatan ringan/sedang tersebar.
        for ($i = 0; $i < 60; $i++) {
            $target = $s[($i * 7) % $s->count()];
            $kode = $i % 6 === 5 ? ['P-BLS', 'P-HP', 'P-TLK'][$i % 3] : $ringan[$i % 4];
            $this->jalankan(CatatPelanggaran::class, [
                'santri_id' => $target->id, 'pelanggaran_kategori_id' => $kat[$kode],
                'waktu' => now()->subDays(60 - $i)->setTime(7 + $i % 12, 10)->toDateTimeString(),
                'lokasi' => ['Masjid', 'Kelas', 'Asrama', 'Kantin'][$i % 4], 'sumber' => 'manual',
            ]);
        }

        // Satu santri melewati ambang → Surat Panggilan Wali terbit otomatis (D-067).
        $bermasalah = $s[3] ?? $s->first();

        if ($bermasalah !== null) {
            foreach (['P-KLR', 'P-HP', 'P-KLH'] as $n => $kode) {
                $this->jalankan(CatatPelanggaran::class, [
                    'santri_id' => $bermasalah->id, 'pelanggaran_kategori_id' => $kat[$kode],
                    'waktu' => now()->subDays(10 - $n * 4)->setTime(16, 30)->toDateTimeString(),
                    'uraian' => ['Keluar pondok tanpa izin ke warnet.', 'Kedapatan membawa HP di asrama.', 'Berkelahi dengan teman sekamar.'][$n],
                    'lokasi' => ['Gerbang belakang', 'Asrama', 'Asrama'][$n], 'sumber' => 'manual',
                ]);
            }

            $kasus = (int) $this->jalankan(BukaKasusBk::class, [
                'santri_id' => $bermasalah->id, 'judul' => 'Pendampingan disiplin & adaptasi asrama', 'kategori' => 'disiplin',
                'ringkasan' => 'Poin melewati ambang surat panggilan; perlu pendampingan konselor.',
            ])->data['id'];
            $this->jalankan(CatatKonseling::class, [
                'jenis' => 'individu', 'santri_ids' => [$bermasalah->id], 'kasus_bk_id' => $kasus,
                'waktu' => now()->subDays(2)->setTime(10, 0)->toDateTimeString(), 'topik' => 'Adaptasi asrama',
                'catatan_rahasia' => 'Santri merasa rindu rumah dan sulit tidur; konflik dengan teman sekamar dipicu salah paham.',
                'tindak_lanjut_rahasia' => 'Sesi lanjutan pekan depan; koordinasi dengan musyrif.',
            ]);
        }

        // Prestasi (sebagian mengurangi poin).
        foreach ([[0, 'Juara 1 MHQ 1 Juz', 'tahfidz', 'kabupaten', 'R-KAB'], [5, 'Juara 2 Pidato Bahasa Arab', 'bahasa', 'provinsi', 'R-PRV'], [8, 'Juara 3 Lari 100 m', 'olahraga', 'pondok', 'R-PDK'], [12, 'Finalis Olimpiade Sains', 'akademik', 'nasional', null]] as [$n, $judul, $bidang, $tingkat, $kode]) {
            if (! isset($s[$n])) {
                continue;
            }

            $this->jalankan(CatatPrestasi::class, [
                'santri_id' => $s[$n]->id, 'judul' => $judul, 'bidang' => $bidang, 'tingkat' => $tingkat,
                'peringkat' => str_contains($judul, 'Finalis') ? 'Finalis' : 'Juara', 'penyelenggara' => 'Panitia '.ucfirst($tingkat),
                'tanggal' => today()->subDays(15 + $n)->toDateString(), 'pelanggaran_kategori_id' => $kode === null ? null : $kat[$kode],
            ]);
        }

        // Tes minat karier RIASEC untuk 4 santri.
        foreach ($s->take(4) as $n => $santri1) {
            $jawaban = [];

            foreach (array_keys(Riasec::BUTIR) as $k => $kode) {
                $jawaban[$kode] = ($k + $n * 3) % 3;
            }

            $this->jalankan(SimpanTesRiasec::class, ['santri_id' => $santri1->id, 'tanggal' => today()->subDays(30)->toDateString(), 'jawaban' => $jawaban]);
        }
    }

    /** @param  Collection<int, Santri>  $santri */
    private function uks(Collection $santri): void
    {
        $s = $santri->values();
        $kunjungan = [
            [1, 'Pusing dan mual setelah olahraga', 37.2, 'Istirahat, minum air hangat', 'Antasida 1 tablet', 'istirahat_asrama', null],
            [2, 'Demam tinggi sejak semalam', 39.1, 'Kompres, observasi 2 jam', 'Paracetamol 500 mg', 'dijemput_wali', null],
            [4, 'Luka robek di telapak tangan', 36.8, 'Pembersihan luka & balut', null, 'dirujuk_rs', 'RSUD Kabupaten'],
            [6, 'Batuk pilek', 37.4, 'Edukasi etika batuk', 'Obat batuk sirup', 'kembali_kelas', null],
            [9, 'Sakit gigi', 36.9, null, null, null, null],
        ];

        foreach ($kunjungan as [$n, $keluhan, $suhu, $tindakan, $obat, $pulang, $rujukan]) {
            if (! isset($s[$n])) {
                continue;
            }

            $this->jalankan(CatatKunjunganUks::class, array_filter([
                'santri_id' => $s[$n]->id, 'waktu_datang' => now()->subDays($n)->setTime(9 + $n % 6, 0)->toDateTimeString(),
                'keluhan' => $keluhan, 'suhu' => $suhu, 'tindakan_medis' => $tindakan, 'obat' => $obat,
                'kondisi_pulang' => $pulang, 'rujukan_ke' => $rujukan,
            ], fn (mixed $v): bool => $v !== null));
        }

        foreach ($s->take(20) as $n => $santri1) {
            $this->jalankan(CatatPemeriksaanUks::class, [
                'santri_id' => $santri1->id, 'tanggal' => today()->subDays(40)->toDateString(),
                'tinggi_cm' => 140 + ($n * 3) % 25, 'berat_kg' => 32 + ($n * 7) % 28,
                'gigi' => $n % 5 === 0 ? 'perlu_perawatan' : 'baik', 'mata' => $n % 8 === 0 ? 'perlu_rujukan' : 'normal',
            ]);
        }

        $this->jalankan(CatatImunisasi::class, [
            'santri_ids' => $s->take(30)->pluck('id')->all(), 'jenis' => 'BIAS Td', 'dosis' => '1',
            'tanggal' => today()->subDays(50)->toDateString(), 'pelaksana' => 'Puskesmas Kecamatan',
        ]);
    }

    /**
     * @param  Collection<int, Kelas>  $kelas
     * @param  Collection<int, Santri>  $santri
     */
    private function kesiswaan(Unit $unit, Collection $kelas, Collection $santri, ?Pegawai $pembina): void
    {
        $kolom = array_map(fn (Kebiasaan $k): string => $k->value, Kebiasaan::cases());
        $pertama = $santri->where('kelas_id', $kelas->first()?->id)->values();

        for ($hari = 6; $hari >= 0; $hari--) {
            $this->jalankan(IsiKebiasaanHarian::class, [
                'tanggal' => today()->subDays($hari)->toDateString(), 'sumber' => 'wali_kelas',
                'entri' => $pertama->map(function (Santri $s, int $n) use ($kolom, $hari): array {
                    $baris = ['santri_id' => $s->id];

                    foreach ($kolom as $i => $k) {
                        $baris[$k] = ($n + $i + $hari) % 5 !== 0;
                    }

                    return $baris;
                })->all(),
            ]);
        }

        foreach ([['Pramuka', 'kepemimpinan', 'Sabtu 14.00'], ['Kaligrafi', 'seni', 'Ahad 09.00'], ['Futsal', 'olahraga', 'Kamis 16.00']] as $i => [$nama, $bidang, $jadwal]) {
            $id = (int) $this->jalankan(BuatEkskul::class, [
                'unit_id' => $unit->id, 'nama' => $nama, 'bidang' => $bidang, 'pembina_id' => $i === 0 ? $pembina?->id : null,
                'jadwal' => $jadwal, 'tempat' => ['Lapangan', 'Aula', 'Lapangan futsal'][$i], 'kapasitas' => 40,
            ])->data['id'];
            $anggota = $santri->values()->filter(fn (Santri $s, int $n): bool => $n % 3 === $i)->values();
            $this->jalankan(AturAnggotaEkskul::class, ['ekskul_id' => $id, 'santri_ids' => $anggota->pluck('id')->all()]);

            for ($pekan = 3; $pekan >= 1; $pekan--) {
                $this->jalankan(CatatPresensiEkskul::class, [
                    'ekskul_id' => $id, 'tanggal' => today()->subWeeks($pekan)->toDateString(),
                    'entri' => $anggota->map(fn (Santri $s, int $n): array => ['santri_id' => $s->id, 'status' => ($n + $pekan) % 9 === 0 ? 'izin' : 'hadir'])->all(),
                ]);
            }

            $this->jalankan(NilaiEkskul::class, [
                'ekskul_id' => $id, 'semester' => 'ganjil',
                'entri' => $anggota->map(fn (Santri $s, int $n): array => ['santri_id' => $s->id, 'nilai' => ['A', 'B', 'B', 'C'][$n % 4]])->all(),
            ]);
        }
    }

    private function bsan(Unit $unit, ?Kelas $kelas): void
    {
        $survei = $this->jalankan(BukaSurveiRasaAman::class, [
            'unit_id' => $unit->id, 'judul' => 'Survei Rasa Aman Semester Ganjil',
            'mulai' => today()->subDays(7)->toDateString(), 'selesai' => today()->addDays(14)->toDateString(),
        ]);
        $butir = array_keys(SurveiRasaAman::BUTIR);

        for ($r = 0; $r < 24; $r++) {
            $jawaban = [];

            foreach ($butir as $i => $k) {
                $jawaban[$k] = 1 + (($r * 3 + $i * 5) % 7 === 0 ? 0 : (($r + $i) % 4 === 0 ? 1 : 2 + ($r + $i) % 2));
            }

            $this->jalankan(IsiSurveiRasaAman::class, [
                'kode' => $survei->data['kode'], 'kelas_id' => $kelas?->id, 'jk' => $r % 2 === 0 ? 'L' : 'P', 'jawaban' => $jawaban,
            ], Actor::publik());
        }

        $this->jalankan(KirimLaporanPerundungan::class, [
            'unit_id' => $unit->id, 'mode' => 'anonim', 'jenis' => 'verbal', 'lokasi' => 'Asrama',
            'tanggal_kejadian' => today()->subDays(4)->toDateString(), 'korban' => 'Teman sekamar saya',
            'isi_laporan' => 'Teman sekamar sering diejek dengan julukan yang tidak pantas oleh beberapa kakak kelas setiap malam.',
        ], Actor::publik());
        $this->jalankan(KirimLaporanPerundungan::class, [
            'unit_id' => $unit->id, 'mode' => 'rahasia', 'pelapor_nama' => 'Santri kelas 1', 'jenis' => 'siber',
            'korban' => 'Saya sendiri', 'isi_laporan' => 'Foto saya disebarkan di grup kelas dengan keterangan yang mengejek.',
        ], Actor::publik());
    }
}
