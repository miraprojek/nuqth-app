<?php

namespace App\Support\Dokumen;

use App\Models\KelasSantri;
use App\Models\Santri;
use App\Support\Koperasi\Code128;
use App\Support\Surat\LogoSurat;
use App\Support\Surat\ProfilSurat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Isi dan ornamen Kartu Santri portrait CR80 (D-231, docs/STANDAR-PDF.md). Kop, logo, dan pengesah dari `ProfilSurat` unit santri.
 * Tanpa NIK, NISN, tanggal lahir, PIN, atau saldo: kartu tergantung di leher dan mudah hilang.
 */
final class DataKartuSantri
{
    /** Batas janji santri yang muat di sisi belakang; yang lebih panjang diganti ketentuan, tidak dipotong. */
    public const MAKS_JANJI = 180;

    /** Lembar A4: kartu 54 × 85,6 mm, 3 × 3, jarak 4 mm, blok di tengah supaya bolak-balik tetap sejajar. */
    public const LEBAR = 54.0;

    public const TINGGI = 85.6;

    public const JARAK = 4.0;

    public const KIRI = 20.0;

    public const ATAS = 16.1;

    /**
     * @param  Collection<int, Santri>  $santri
     * @return list<array<string, mixed>>
     */
    public static function untuk(Collection $santri): array
    {
        $santri->loadMissing(['unit', 'rombelAktif.kelas' => fn ($q) => $q->withoutGlobalScopes()]);
        $profil = [];
        $qr = app(DokumenSantri::class);

        return array_values($santri->map(function (Santri $s) use (&$profil, $qr): array {
            $u = $profil[$s->unit_id] ??= self::unit($s->unit_id);
            $barcode = Code128::svg((string) $s->nis);
            [$nama, $pt] = self::nama($s->nama);

            return [
                ...$u,
                'nama' => $nama, 'nama_pt' => $pt, 'inisial' => MonogramPdf::inisial($s->nama),
                'nis' => (string) $s->nis, 'unit' => $s->unit->nama,
                'rombel' => $s->rombelAktif->map(fn (KelasSantri $r): string => $r->kelas->nama)->implode(' · ') ?: '–',
                'angkatan' => $s->tanggal_masuk?->format('Y') ?? '–',
                'status' => $s->status->getLabel(), 'aktif' => $s->status->value === 'aktif',
                'foto' => FotoSantriPdf::dataUri($s),
                'qr' => $qr->qr($s->isiQr(), 320),
                'barcode' => $barcode === null ? null : 'data:image/svg+xml;base64,'.base64_encode($barcode),
            ];
        })->all());
    }

    /**
     * Urutan sembilan slot satu lembar; sisi belakang dicerminkan per baris supaya jatuh tepat di balik sisi depannya (balik sisi panjang).
     *
     * @template T
     *
     * @param  list<T>  $kartu
     * @return array<int, T> slot (0–8) => kartu
     */
    public static function slot(array $kartu, bool $belakang): array
    {
        $hasil = [];

        foreach ($kartu as $i => $k) {
            $hasil[$belakang ? intdiv($i, 3) * 3 + 2 - $i % 3 : $i] = $k;
        }

        return $hasil;
    }

    /** Bintang delapan bergaris Kuningan tipis untuk latar gelap sisi depan. */
    public static function pola(): string
    {
        $garis = '';

        for ($y = 0; $y <= 5; $y++) {
            for ($x = 0; $x <= 5; $x++) {
                [$cx, $cy] = [$x * 12 - 2 + ($y % 2) * 6, $y * 9 + 2];
                $titik = [];

                foreach (range(0, 15) as $i) {
                    $r = $i % 2 === 0 ? 5.0 : 3.83;
                    $titik[] = round($cx + $r * cos($i * M_PI / 8), 2).' '.round($cy + $r * sin($i * M_PI / 8), 2);
                }

                $garis .= 'M'.implode('L', $titik).'Z';
            }
        }

        return self::svg('0 0 54 46', "<path d=\"{$garis}\" fill=\"none\" stroke=\"#C9A227\" stroke-width=\".18\" stroke-opacity=\".22\"/>");
    }

    /** Garis potong satu lembar A4: di tepi blok dan di sela kartu, tidak pernah di atas kartu. */
    public static function garisPotong(): string
    {
        $jalur = '';
        $xAkhir = self::KIRI + 3 * self::LEBAR + 2 * self::JARAK;
        $yAkhir = self::ATAS + 3 * self::TINGGI + 2 * self::JARAK;

        foreach (range(0, 2) as $i) {
            $x = self::KIRI + $i * (self::LEBAR + self::JARAK);
            $y = self::ATAS + $i * (self::TINGGI + self::JARAK);

            foreach ([$x, $x + self::LEBAR] as $gx) {
                $jalur .= "M{$gx} ".(self::ATAS - 7).'v5M'.$gx.' '.($yAkhir + 2).'v5';
            }

            foreach ([$y, $y + self::TINGGI] as $gy) {
                $jalur .= 'M'.(self::KIRI - 7)." {$gy}h5M".($xAkhir + 2)." {$gy}h5";
            }
        }

        foreach ([1, 2] as $i) {
            foreach (range(0, 2) as $k) {
                $sx = self::KIRI + $i * (self::LEBAR + self::JARAK) - 2.8;
                $sy = self::ATAS + $i * (self::TINGGI + self::JARAK) - 2.8;

                foreach ([0, self::LEBAR] as $d) {
                    $jalur .= 'M'.(self::KIRI + $k * (self::LEBAR + self::JARAK) + $d)." {$sy}v1.6";
                }

                foreach ([0, self::TINGGI] as $d) {
                    $jalur .= "M{$sx} ".(self::ATAS + $k * (self::TINGGI + self::JARAK) + $d).'h1.6';
                }
            }
        }

        return self::svg('0 0 210 297', "<path d=\"{$jalur}\" fill=\"none\" stroke=\"#5A6863\" stroke-width=\".15\"/>");
    }

    /** @return array{0: string, 1: float} nama dan ukuran huruf supaya paling banyak dua baris di lebar 47 mm */
    private static function nama(string $nama): array
    {
        $n = mb_strlen($nama);

        return [Str::limit($nama, 60, '…'), match (true) {
            $n <= 32 => 9.5, $n <= 44 => 8.0, $n <= 54 => 6.8, default => 6.2
        }];
    }

    /** @return array<string, string|null> */
    private static function unit(int $unitId): array
    {
        $p = ProfilSurat::untuk($unitId);
        $kop = ProfilSurat::kop($p);

        return [
            'lembaga' => $p['lembaga'], 'yayasan' => $p['yayasan'], 'logo' => LogoSurat::dataUri($p['logo']) ?? MonogramPdf::dataUri($p['lembaga']),
            'alamat' => $kop['alamat'], 'kontak' => KopLembaga::kontak($p['telepon'], null), 'kota' => $p['kota'],
            'pengesah' => $p['penandatangan']['nama'], 'jabatan' => $p['penandatangan']['jabatan'],
        ];
    }

    private static function svg(string $kotak, string $isi): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode("<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"{$kotak}\">{$isi}</svg>");
    }
}
