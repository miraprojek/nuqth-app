<?php

namespace App\Support\Potensi;

use App\Enums\JenisDokumenVerifikasi;
use App\Enums\RespondenPotensi;
use App\Enums\Semester;
use App\Models\PotensiButir;
use App\Models\PotensiDimensi;
use App\Models\PotensiHasil;
use App\Models\PotensiInstrumen;
use App\Models\PotensiKategori;
use App\Models\PotensiLembar;
use App\Models\PotensiTeks;
use App\Support\Verifikasi\VerifikasiDokumenService;

/**
 * Jembatan DB ↔ mesin murni: menyusun masukan `HitungPotensi`, membekukan hasil + narasi, dan menerbitkan QR `KM.`.
 * Dipanggil dari dalam Action (portal, kertas, impor, hitung ulang) di dalam transaksinya.
 */
final class PengolahHasil
{
    /** Rata-rata kelas baru dipakai di narasi setelah cukup banyak yang selesai (D-191). */
    public const MIN_RATA_KELAS = 5;

    public function __construct(private readonly VerifikasiDokumenService $verifikasi) {}

    /**
     * Saring jawaban kiriman klien: hanya butir lembar ini dan nilai yang sah untuk skalanya.
     *
     * @param  array<array-key, mixed>  $jawaban
     * @return array<string, int|string>
     */
    public static function bersihkan(PotensiInstrumen $instrumen, array $jawaban): array
    {
        $bersih = [];

        foreach ($instrumen->butirPakai() as $b) {
            $v = $jawaban[$b->kode_butir] ?? null;

            if (! is_scalar($v)) {
                continue;
            }

            $nilai = match ($instrumen->skala) {
                'YA_TIDAK' => ($ya = HitungPotensi::normalisasi($v)) === null ? null : (int) $ya,
                'LIKERT_4' => in_array((int) $v, range(1, 4), true) ? (int) $v : null,
                'LIKERT_5' => in_array((int) $v, range(1, 5), true) ? (int) $v : null,
                default => mb_substr((string) $v, 0, 10),
            };

            if ($nilai !== null && $nilai !== '') {
                $bersih[$b->kode_butir] = $nilai;
            }
        }

        return $bersih;
    }

    /** @return array<string, mixed> */
    public static function hitung(PotensiInstrumen $instrumen, PotensiLembar $lembar): array
    {
        return HitungPotensi::hitung([
            'metode' => $instrumen->metode_skor->value,
            'skala' => $instrumen->skala,
            'jenis' => $instrumen->jenis_analisis,
            'ambang' => $instrumen->ambang_dominan,
            'fallback' => $instrumen->fallback_maks,
            'min_detik' => $instrumen->min_detik_wajar,
            'dimensi' => array_values($instrumen->dimensiPakai()->map(fn (PotensiDimensi $d): array => ['kode' => $d->kode, 'nama' => $d->nama, 'urut' => $d->urut])->all()),
            'butir' => array_values($instrumen->butirPakai()->map(fn (PotensiButir $b): array => ['id' => $b->kode_butir, 'kode_dimensi' => $b->kode_dimensi, 'arah' => $b->arah, 'kunci' => $b->kunci])->all()),
            'jawaban' => $lembar->jawaban,
            'kategori' => array_values($instrumen->kategori()->get()->map(fn (PotensiKategori $k): array => ['dimensi_kode' => $k->dimensi_kode, 'batas_atas' => $k->batas_atas, 'label' => $k->label])->all()),
            'durasi' => $lembar->durasi_detik,
            'kosong_tidak' => $lembar->sumber === 'IMPOR',
        ]);
    }

    /** Hitung di server lalu simpan hasil, narasi, dan QR satu lembar yang sudah selesai. */
    public function simpan(PotensiLembar $lembar, ?int $userId, ?string $kodeLama = null): PotensiHasil
    {
        $sesi = $lembar->sesi;
        $instrumen = $sesi->instrumen;
        $h = self::hitung($instrumen, $lembar);

        $hasil = PotensiHasil::query()->withoutGlobalScope('unit')->firstOrNew(['lembar_id' => $lembar->id]);
        $hasil->fill([
            'unit_id' => $sesi->unit_id, 'sesi_id' => $sesi->id, 'santri_id' => $lembar->santri_id, 'kelas_id' => $lembar->kelas_id,
            'instrumen_id' => $instrumen->id, 'jenis_analisis' => $instrumen->jenis_analisis, 'responden' => $lembar->responden,
            ...array_intersect_key($h, array_flip(['skor', 'maks', 'persen', 'kategori', 'rerata', 'skor_total', 'persentil', 'dominan', 'dasar_dominan', 'urutan', 'gaya_belajar', 'flag_kualitas', 'versi_mesin'])),
            'narasi' => $hasil->exists ? $hasil->narasi : [],
            'dihitung_at' => $lembar->selesai_at ?? now(),
        ])->save();

        $this->narasikan($hasil, $lembar);

        if ($instrumen->jenis_analisis === 'KM' && $lembar->responden === RespondenPotensi::Santri) {
            $hasil->update(['dokumen_verifikasi_id' => $this->terbitkan($hasil, $userId, $kodeLama)]);
        }

        return $hasil;
    }

    /** Susun ulang narasi KM memakai rata-rata kelas saat ini. Angket pengamat hanya menjadi bahan triangulasi, tanpa narasi. */
    public function narasikan(PotensiHasil $hasil, PotensiLembar $lembar): void
    {
        if ($hasil->jenis_analisis !== 'KM' || $hasil->responden !== RespondenPotensi::Santri) {
            return;
        }

        $instrumen = $hasil->instrumen;
        $dimensi = [];

        foreach ($instrumen->dimensiPakai() as $d) {
            $dimensi[$d->kode] = ['nama' => $d->nama, 'deskripsi' => array_map(strval(...), $d->deskripsi)];
        }

        $teks = fn (string $kategori) => PotensiTeks::untuk($hasil->unit_id, $kategori);
        $n = SusunNarasiKm::susun(
            [...$hasil->only(['persen', 'kategori', 'dominan', 'dasar_dominan', 'urutan', 'gaya_belajar', 'flag_kualitas']), 'ambang' => (float) ($instrumen->ambang_dominan ?? 70)],
            $dimensi,
            [
                'template' => $teks('template_narasi')->map(fn (PotensiTeks $t): string => $t->isi)->all(),
                'arketipe' => $teks('arketipe')->map(fn (PotensiTeks $t): array => ['label' => (string) $t->judul, 'deskripsi' => $t->isi, 'bidang' => (string) ($t->data['bidang'] ?? '')])->all(),
                'flag' => $teks('flag')->map(fn (PotensiTeks $t): string => $t->isi)->all(),
                'disclaimer' => $instrumen->disclaimer,
            ],
            $lembar->santri->nama,
            self::rataKelas($hasil),
        );

        $hasil->update(['narasi' => $n, 'label_profil' => $n['label_profil']]);
    }

    /** @return array<string, float>|null */
    private static function rataKelas(PotensiHasil $hasil): ?array
    {
        if ($hasil->kelas_id === null) {
            return null;
        }

        $kelas = PotensiHasil::query()->withoutGlobalScope('unit')->diri($hasil->jenis_analisis)->where('sesi_id', $hasil->sesi_id)->where('kelas_id', $hasil->kelas_id)->get(['id', 'persen']);

        return $kelas->count() < self::MIN_RATA_KELAS ? null
            : array_map(fn (string $k): float => StatistikPotensi::rata(array_values($kelas->map(fn (PotensiHasil $h): float => (float) ($h->persen[$k] ?? 0))->all())), array_combine($hasil->urutan, $hasil->urutan));
    }

    private function terbitkan(PotensiHasil $hasil, ?int $userId, ?string $kodeLama): int
    {
        $sesi = $hasil->sesi;
        $santri = $hasil->santri;
        $ta = $sesi->tahunAjaran;

        return $this->verifikasi->terbitkan([
            'jenis' => JenisDokumenVerifikasi::PotensiKm,
            'unit_id' => $sesi->unit_id,
            'subjek_type' => 'santri',
            'subjek_id' => $santri->id,
            // Unit + id sesi di label: dua sesi atau dua unit tidak saling menandai DIGANTI (D-180).
            'periode_label' => "{$ta->nama} ".($sesi->semester === Semester::Ganjil ? 'Ganjil' : 'Genap')." · {$sesi->unit->kode} · Sesi {$sesi->id}",
            'tahun_semester' => substr($ta->nama, 0, 4).'-'.$sesi->semester->value,
            'final' => true,
            'payload' => ['lembar' => $hasil->lembar_id, 'santri' => $santri->id, 'skor' => $hasil->skor, 'maks' => $hasil->maks, 'dominan' => $hasil->dominan, 'tanggal' => $hasil->dihitung_at->toDateString()],
            'metadata' => [
                'lembaga' => $sesi->unit->nama, 'pemilik' => VerifikasiDokumenService::samarkanNama($santri->nama),
                'nis' => VerifikasiDokumenService::samarkanNis($santri->nis), 'kelas' => $hasil->kelas?->nama, 'cakupan' => $sesi->nama,
            ],
            'kode_lama' => $kodeLama,
        ], $userId)->id;
    }
}
