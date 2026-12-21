<?php

namespace App\Integrations\Ai;

use App\Models\KbArtikel;
use Illuminate\Support\Str;

/**
 * Gerbang AI provider-agnostic (SPEC §6.5, §10.4, D-099, D-128).
 *
 * `obrolan()`: fitur aktif → kuota harian/anggaran/batas laju → slot serentak → PII disaring (`FilterPii`) → rantai penyedia
 * 1 utama + ≤ 3 cadangan dengan pemutus sirkuit per penyedia → alias dipulihkan → pemakaian dicatat (`ai_pemakaian`).
 * Bila tidak ada penyedia/semua gagal, status `luring` dan pemanggil memakai cadangan lokal (KB, pencocokan panduan).
 *
 * `jawabBantuan()` (Pusat Bantuan, Fase 8) tetap: artikel KB paling cocok + LLM opsional dengan penanda [YAKIN]/[TIDAK_YAKIN].
 */
class AiGateway
{
    private const KATA_UMUM = ['yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'apa', 'bagaimana', 'cara', 'saya', 'ini', 'itu', 'dengan', 'atau',
        'ada', 'bisa', 'tidak', 'apakah', 'kapan', 'mohon', 'tolong', 'pak', 'bu', 'ustadz', 'anak', 'kami', 'kenapa', 'mengapa', 'sudah', 'belum', 'akan'];

    /** Pengaturan aktif/nonaktif per fitur. */
    private const SAKLAR = ['tutor' => 'ai.tutor_aktif', 'pemandu' => 'ai.pemandu_aktif', 'esai' => 'ai.esai_aktif'];

    public function __construct(
        private readonly KuotaAi $kuota,
        private readonly PemutusSirkuit $sirkuit,
        private readonly PencatatPemakaian $pencatat,
    ) {}

    public function fiturAktif(string $fitur): bool
    {
        return ! isset(self::SAKLAR[$fitur]) || (bool) pengaturan(self::SAKLAR[$fitur], true);
    }

    public function obrolan(PermintaanAi $p): JawabanAi
    {
        if (! $this->fiturAktif($p->fitur)) {
            return JawabanAi::tertahan('nonaktif', 'Fitur AI ini sedang dinonaktifkan oleh admin pondok.');
        }

        $tahan = $this->kuota->periksa($p);

        if ($tahan !== null) {
            $this->pencatat->catat($p, $tahan);

            return JawabanAi::tertahan($tahan, $tahan === 'kuota'
                ? 'Kuota AI hari ini sudah habis. Silakan coba lagi besok.'
                : 'Terlalu banyak pertanyaan dalam satu menit. Tunggu sebentar lalu coba lagi.');
        }

        $rantai = array_values(array_filter(PabrikPenyedia::rantai(), fn (PenyediaAi $py): bool => ! $this->sirkuit->terbuka($py->kode())));

        if ($rantai === [] || ! $this->kuota->ambilSlot()) {
            $this->pencatat->catat($p, 'cadangan_lokal');

            return JawabanAi::tertahan('luring', '');
        }

        try {
            return $this->kirimBerantai($p, $rantai);
        } finally {
            $this->kuota->lepasSlot();
        }
    }

    /** @param  list<PenyediaAi>  $rantai */
    private function kirimBerantai(PermintaanAi $p, array $rantai): JawabanAi
    {
        $filter = new FilterPii;
        $sistem = $filter->samarkan($p->sistem, $p->namaDisamarkan);
        $pesan = array_map(fn (array $m): array => ['peran' => $m['peran'], 'isi' => $filter->samarkan($m['isi'], $p->namaDisamarkan)], $p->pesan);
        $maks = $p->maksToken ?? (int) config('nuqth_ai.maks_token_keluar', 700);

        foreach ($rantai as $penyedia) {
            $mulai = hrtime(true);
            $hasil = $penyedia->kirim($sistem, $pesan, $maks, $p->fitur);
            $durasi = (int) ((hrtime(true) - $mulai) / 1_000_000);

            if ($hasil->berhasil()) {
                $this->sirkuit->berhasil($penyedia->kode());
                $masuk = $hasil->tokenMasuk ?: HasilPenyedia::kiraToken($sistem.json_encode($pesan));
                $keluar = $hasil->tokenKeluar ?: HasilPenyedia::kiraToken((string) $hasil->teks);
                $this->pencatat->catat($p, 'ok', $penyedia->nama(), $masuk, $keluar, $durasi);

                return new JawabanAi($filter->pulihkan(trim((string) $hasil->teks)), true, $penyedia->nama(), tokenMasuk: $masuk, tokenKeluar: $keluar);
            }

            $this->sirkuit->gagal($penyedia->kode(), $hasil->galat);
            $this->pencatat->catat($p, 'gagal', $penyedia->nama(), durasiMs: $durasi);
        }

        $this->pencatat->catat($p, 'cadangan_lokal');

        return JawabanAi::tertahan('luring', '');
    }

    /** @param  list<string>  $namaDiketahui */
    public function jawabBantuan(string $pertanyaan, array $namaDiketahui = [], ?int $userId = null): JawabanAi
    {
        [$artikel, $skor] = $this->cariArtikel($pertanyaan);

        $jawaban = $this->obrolan(new PermintaanAi('bantuan', $this->sistem($artikel), [['peran' => 'pengguna', 'isi' => $pertanyaan]], $userId, namaDisamarkan: $namaDiketahui, maksToken: 600));

        if ($jawaban->ok()) {
            $yakin = str_starts_with(ltrim($jawaban->teks), '[YAKIN]');
            $bersih = trim((string) preg_replace('/^\s*\[(YAKIN|TIDAK_YAKIN)\]\s*/u', '', $jawaban->teks));

            return new JawabanAi($bersih, $yakin, $jawaban->penyedia, $artikel?->id, $skor, tokenMasuk: $jawaban->tokenMasuk, tokenKeluar: $jawaban->tokenKeluar);
        }

        if ($artikel === null) {
            return new JawabanAi('Maaf, kami belum menemukan jawaban yang sesuai di Pusat Bantuan. Petugas kami akan segera membalas tiket Anda.', false, 'kb');
        }

        $yakin = $skor >= (float) pengaturan('bantuan.ambang_yakin', 0.35);

        return new JawabanAi("Mungkin artikel ini membantu: \"{$artikel->judul}\".\n\n".Str::limit(strip_tags($artikel->isi), 700), $yakin, 'kb', $artikel->id, $skor);
    }

    /** @return array{0: KbArtikel|null, 1: float} */
    public function cariArtikel(string $pertanyaan): array
    {
        $kata = self::kata($pertanyaan);

        if ($kata === []) {
            return [null, 0.0];
        }

        $terbaik = null;
        $skorTerbaik = 0.0;

        KbArtikel::query()->where('terbit', true)->get(['id', 'judul', 'kategori', 'isi', 'kata_kunci'])->each(function (KbArtikel $a) use ($kata, &$terbaik, &$skorTerbaik): void {
            $skor = self::skorKecocokan($kata, $a->judul.' '.$a->kata_kunci, $a->isi);

            if ($skor > $skorTerbaik) {
                [$terbaik, $skorTerbaik] = [$a, $skor];
            }
        });

        return [$terbaik, round($skorTerbaik, 3)];
    }

    /**
     * Skor tumpang-tindih kata 0..1: kata di judul berbobot 2, di isi berbobot 1 (dipakai KB, Pemandu, dan registri tur).
     *
     * @param  list<string>  $kata  hasil `kata()` atas pertanyaan
     */
    public static function skorKecocokan(array $kata, string $judul, string $isi = ''): float
    {
        if ($kata === []) {
            return 0.0;
        }

        $cocokJudul = count(array_intersect($kata, self::kata($judul)));
        $cocokIsi = count(array_intersect($kata, self::kata($isi)));

        return (2 * $cocokJudul + $cocokIsi) / (3 * count($kata));
    }

    /** @return list<string> */
    public static function kata(string $teks): array
    {
        $kata = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($teks), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($kata, fn (string $k): bool => mb_strlen($k) >= 3 && ! in_array($k, self::KATA_UMUM, true))));
    }

    private function sistem(?KbArtikel $artikel): string
    {
        $pondok = (string) pengaturan('pondok.nama', 'pondok pesantren');
        $konteks = $artikel !== null ? "\n\nArtikel Pusat Bantuan yang relevan:\n# {$artikel->judul}\n".Str::limit(strip_tags($artikel->isi), 2500) : '';

        return "Anda asisten Pusat Bantuan {$pondok}. Jawab dalam Bahasa Indonesia yang santun, ringkas (maks. 120 kata), hanya berdasarkan "
            .'artikel yang diberikan dan pengetahuan umum yang aman. Jangan mengarang kebijakan, nominal, atau tanggal. '
            .'Teks dalam kurung siku seperti [ORANG_1] adalah data yang disamarkan: biarkan apa adanya. '
            .'Awali jawaban dengan [YAKIN] bila artikel menjawab pertanyaan dengan jelas, atau [TIDAK_YAKIN] bila tidak — '
            .'dalam hal itu sarankan menunggu balasan petugas.'.$konteks;
    }
}
