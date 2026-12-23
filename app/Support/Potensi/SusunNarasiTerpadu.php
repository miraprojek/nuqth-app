<?php

namespace App\Support\Potensi;

/**
 * Narasi Profil Potensi Terpadu (SPEK-ANALISIS-POTENSI §B7.5): murni, tanpa AI dan tanpa DB. Setiap sumber menjadi satu kunci
 * (`km`, `eq`, `sq`, `penalaran`, `iq`) supaya bagian yang tidak boleh dibaca bisa dibuang per pembaca. Angka IQ tidak pernah masuk ke sini.
 */
final class SusunNarasiTerpadu
{
    /** Bagian rekomendasi pada profil. */
    public const BIDANG = ['belajar' => 'Gaya belajar & metode', 'kegiatan' => 'Ekstrakurikuler & kegiatan', 'penjurusan' => 'Arah penjurusan', 'pendampingan' => 'Catatan pendampingan'];

    /**
     * Aturan silang yang seluruh syaratnya terpenuhi, menurut urutan aturan.
     *
     * @param  array<string, array{judul: string, isi: string, data: array<string, mixed>}>  $aturan  kunci → isi `potensi_teks`
     * @param  array<string, array{persen: array<string, float|int>, dominan: list<string>}>  $hasil  KM|EQ|SQ → hasil
     * @return list<array{kunci: string, judul: string, isi: string, bidang: string}>
     */
    public static function silang(array $aturan, array $hasil): array
    {
        $kena = [];

        foreach ($aturan as $kunci => $a) {
            $syarat = $a['data']['syarat'] ?? [];

            if (is_array($syarat) && $syarat !== [] && array_filter($syarat, fn (array $s): bool => ! self::terpenuhi($s, $hasil)) === []) {
                $bidang = (string) ($a['data']['bidang'] ?? '');
                $kena[] = ['kunci' => (string) $kunci, 'judul' => $a['judul'], 'isi' => $a['isi'], 'bidang' => isset(self::BIDANG[$bidang]) ? $bidang : 'pendampingan'];
            }
        }

        return $kena;
    }

    /**
     * @param  array<string, mixed>  $syarat
     * @param  array<string, array{persen: array<string, float|int>, dominan: list<string>}>  $hasil
     */
    private static function terpenuhi(array $syarat, array $hasil): bool
    {
        $h = $hasil[$syarat['sumber'] ?? ''] ?? null;
        $persen = $h['persen'][$syarat['dimensi'] ?? ''] ?? null;

        if ($h === null || $persen === null || array_intersect(array_keys($syarat), ['dominan', 'persen_di_atas', 'persen_maks']) === []) {
            return false; // sumber belum ada, atau aturan tanpa pembatas
        }

        return (! ($syarat['dominan'] ?? false) || in_array($syarat['dimensi'], $h['dominan'], true))
            && (! isset($syarat['persen_di_atas']) || $persen > $syarat['persen_di_atas'])
            && (! isset($syarat['persen_maks']) || $persen <= $syarat['persen_maks']);
    }

    /**
     * @param  array<string, array<string, string>>  $isian  kunci bagian → isian template; bagian tanpa data tidak dikirim
     * @param  array<string, string>  $template
     * @return array<string, string>
     */
    public static function susun(array $isian, array $template, string $nama): array
    {
        $isian['penutup'] = ['panggilan' => SusunNarasiKm::panggilan($nama)];
        $hasil = [];

        foreach (['km', 'eq', 'sq', 'penalaran', 'iq', 'penutup'] as $k) {
            if (isset($isian[$k])) {
                $hasil[$k] = trim((string) preg_replace('/\s+/u', ' ', SusunNarasiEqSq::isi($template[strtoupper($k)] ?? '', ['nama' => $nama, ...$isian[$k]])));
            }
        }

        return array_filter($hasil, fn (string $t): bool => $t !== '');
    }
}
