<?php

namespace App\Support\Pembinaan;

/**
 * Inventori minat RIASEC (Holland) ringkas untuk bimbingan karier (SPEC §6.7). 30 butir (5 per tipe),
 * jawaban 0 = tidak suka, 1 = biasa saja, 2 = suka. Hasil = bahan diskusi konselor, bukan keputusan.
 */
final class Riasec
{
    public const TIPE = [
        'R' => 'Realistik',
        'I' => 'Investigatif',
        'A' => 'Artistik',
        'S' => 'Sosial',
        'E' => 'Enterprising (wirausaha)',
        'C' => 'Konvensional',
    ];

    /** @var array<string, array{0: string, 1: string}> kode butir => [tipe, pernyataan] */
    public const BUTIR = [
        'r1' => ['R', 'Memperbaiki alat elektronik atau mesin'],
        'r2' => ['R', 'Bercocok tanam atau merawat hewan'],
        'r3' => ['R', 'Membuat kerajinan kayu atau logam'],
        'r4' => ['R', 'Kegiatan luar ruang seperti pramuka dan berkemah'],
        'r5' => ['R', 'Merakit atau membongkar perangkat'],
        'i1' => ['I', 'Melakukan percobaan di laboratorium'],
        'i2' => ['I', 'Memecahkan soal matematika yang menantang'],
        'i3' => ['I', 'Membaca tentang sains dan penemuan baru'],
        'i4' => ['I', 'Meneliti sebab suatu peristiwa'],
        'i5' => ['I', 'Belajar pemrograman komputer'],
        'a1' => ['A', 'Menggambar, melukis, atau mendesain'],
        'a2' => ['A', 'Menulis cerita, puisi, atau syair'],
        'a3' => ['A', 'Bermain musik atau melantunkan nasyid'],
        'a4' => ['A', 'Membuat video atau fotografi'],
        'a5' => ['A', 'Berlatih kaligrafi Arab'],
        's1' => ['S', 'Mengajar atau membantu teman belajar'],
        's2' => ['S', 'Merawat orang sakit'],
        's3' => ['S', 'Mendengarkan curhat dan memberi nasihat'],
        's4' => ['S', 'Kegiatan sosial dan bakti masyarakat'],
        's5' => ['S', 'Berdakwah atau mengisi kajian'],
        'e1' => ['E', 'Memimpin organisasi atau kepanitiaan'],
        'e2' => ['E', 'Berjualan atau berbisnis'],
        'e3' => ['E', 'Berpidato atau berdebat'],
        'e4' => ['E', 'Mengajak orang lain ikut sebuah kegiatan'],
        'e5' => ['E', 'Merencanakan usaha atau proyek'],
        'c1' => ['C', 'Mencatat dan merapikan data'],
        'c2' => ['C', 'Mengelola keuangan atau kas kelas'],
        'c3' => ['C', 'Mengikuti prosedur kerja yang rapi'],
        'c4' => ['C', 'Mengarsip dokumen atau surat'],
        'c5' => ['C', 'Bekerja dengan tabel dan angka'],
    ];

    /** @var array<string, array{jurusan: list<string>, karier: list<string>}> */
    public const REKOMENDASI = [
        'R' => ['jurusan' => ['Teknik Mesin', 'Teknik Sipil', 'Agroteknologi', 'Teknik Elektro'], 'karier' => ['Teknisi', 'Insinyur', 'Petani modern', 'Ahli otomotif']],
        'I' => ['jurusan' => ['Kedokteran', 'Matematika', 'Fisika', 'Informatika', 'Farmasi'], 'karier' => ['Peneliti', 'Dokter', 'Programmer', 'Analis data']],
        'A' => ['jurusan' => ['Desain Komunikasi Visual', 'Sastra Arab', 'Arsitektur', 'Film & Televisi'], 'karier' => ['Desainer', 'Penulis', 'Kaligrafer', 'Kreator konten']],
        'S' => ['jurusan' => ['Pendidikan Agama Islam', 'Psikologi', 'Keperawatan', 'Bimbingan Konseling', 'Komunikasi Penyiaran Islam'], 'karier' => ['Guru/ustadz', 'Konselor', 'Perawat', "Da'i"]],
        'E' => ['jurusan' => ['Manajemen', 'Ekonomi Syariah', 'Hukum', 'Ilmu Politik'], 'karier' => ['Wirausahawan', 'Manajer', 'Pengacara', 'Pemimpin organisasi']],
        'C' => ['jurusan' => ['Akuntansi', 'Administrasi Bisnis', 'Perbankan Syariah', 'Kearsipan'], 'karier' => ['Akuntan', 'Staf administrasi', 'Pegawai bank', 'Auditor']],
    ];

    /**
     * @param  array<string, int>  $jawaban
     * @return array{skor: array<string, int>, kode: string, rekomendasi: array{jurusan: list<string>, karier: list<string>}}
     */
    public static function hitung(array $jawaban): array
    {
        $skor = array_fill_keys(array_keys(self::TIPE), 0);

        foreach (self::BUTIR as $kode => [$tipe]) {
            $skor[$tipe] += max(0, min(2, (int) ($jawaban[$kode] ?? 0)));
        }

        // Urut skor turun; seri dipecah urutan baku RIASEC agar hasil deterministik.
        $urut = array_keys(self::TIPE);
        $tipe = $urut;
        usort($tipe, fn (string $a, string $b): int => [$skor[$b], array_search($a, $urut, true)] <=> [$skor[$a], array_search($b, $urut, true)]);
        $kode = implode('', array_slice($tipe, 0, 3));

        $jurusan = [];
        $karier = [];

        foreach (array_slice($tipe, 0, 2) as $t) {
            $jurusan = [...$jurusan, ...self::REKOMENDASI[$t]['jurusan']];
            $karier = [...$karier, ...self::REKOMENDASI[$t]['karier']];
        }

        return ['skor' => $skor, 'kode' => $kode, 'rekomendasi' => ['jurusan' => $jurusan, 'karier' => $karier]];
    }
}
