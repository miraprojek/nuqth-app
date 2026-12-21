<?php

namespace App\Queries\Cbt;

use App\Enums\JenisSoal;
use App\Models\BankSoal;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Models\UjianPeserta;
use App\Support\Cbt\HtmlSoal;
use App\Support\Cbt\UrutanBeku;
use Illuminate\Support\Facades\Cache;

/**
 * Paket soal untuk peserta: TANPA kunci, rubrik, kata kunci, bobot, dan pembahasan (kolomnya bahkan tidak dibaca).
 * Isi bank di-cache per versi (`bank_soal.updated_at`); urutan dan kode opsi mengikuti urutan beku peserta.
 *
 * @phpstan-type Opsi array{k: string, html: string}
 * @phpstan-type Publik array{id: int, jenis: string, html: string, opsi: list<Opsi>, kanan: list<Opsi>}
 */
final class PaketSoal
{
    /** @return list<Publik> */
    public function untuk(UjianPeserta $peserta): array
    {
        $bank = BankSoal::query()->withoutGlobalScopes()->findOrFail((int) $peserta->ujian->bank_soal_id);
        $isi = $this->bank($bank);
        $hasil = [];

        foreach ($peserta->urutan_soal_json ?? [] as $butir) {
            $s = $isi[$butir['id']] ?? null;

            if ($s === null) {
                continue;
            }

            $gambar = fn (array $o): array => ['k' => $o['k'], 'html' => HtmlSoal::pasangGambar($o['html'])];
            $hasil[] = [
                'id' => $s['id'],
                'jenis' => $s['jenis'],
                'html' => HtmlSoal::pasangGambar($s['html']),
                'opsi' => array_map($gambar, isset($butir['o']) ? self::urutkan($s['opsi'], $butir['o']) : $s['opsi']),
                'kanan' => array_map($gambar, isset($butir['k']) ? self::urutkan($s['kanan'], $butir['k']) : []),
            ];
        }

        return $hasil;
    }

    /**
     * Jawaban tersimpan dalam kode tampil, untuk melanjutkan pengerjaan.
     *
     * @return array{jawaban: array<int, mixed>, ragu: array<int, bool>}
     */
    public function jawaban(UjianPeserta $peserta): array
    {
        $butir = array_column($peserta->urutan_soal_json ?? [], null, 'id');
        [$jawaban, $ragu] = [[], []];

        foreach (Jawaban::query()->where('ujian_peserta_id', $peserta->id)->get(['soal_id', 'jawaban', 'ragu']) as $j) {
            if (isset($butir[$j->soal_id])) {
                $jawaban[$j->soal_id] = UrutanBeku::keBrowser($butir[$j->soal_id], $j->jawaban);
                $ragu[$j->soal_id] = $j->ragu;
            }
        }

        return ['jawaban' => $jawaban, 'ragu' => $ragu];
    }

    /** @return array<int, Publik> */
    private function bank(BankSoal $bank): array
    {
        return Cache::remember("cbt:paket:{$bank->id}:{$bank->updated_at->format('Uu')}", now()->addHours(6), function () use ($bank): array {
            $hasil = [];

            foreach ($bank->soal()->get(['id', 'bank_soal_id', 'nomor', 'jenis', 'pertanyaan', 'opsi_json', 'arah_teks']) as $s) {
                $opsi = (array) $s->opsi_json;
                $jodoh = $s->jenis === JenisSoal::Menjodohkan;
                $hasil[$s->id] = [
                    'id' => $s->id,
                    'jenis' => $s->jenis->value,
                    'html' => (string) HtmlSoal::tampil($s->pertanyaan, $s->arah_teks, pakaiGambar: false),
                    'opsi' => self::tampilkan($s, $jodoh ? ($opsi['kiri'] ?? []) : $opsi),
                    'kanan' => self::tampilkan($s, $jodoh ? ($opsi['kanan'] ?? []) : []),
                ];
            }

            return $hasil;
        });
    }

    /**
     * @param  array<int|string, mixed>  $opsi
     * @return list<Opsi>
     */
    private static function tampilkan(Soal $s, array $opsi): array
    {
        return array_values(array_map(fn (array $o): array => ['k' => (string) $o['k'], 'html' => (string) HtmlSoal::tampil($o['t'], $s->arah_teks, pakaiGambar: false)], $opsi));
    }

    /**
     * @param  list<Opsi>  $opsi
     * @param  list<string>  $urut  kunci asli
     * @return list<Opsi> berkode posisi tampil
     */
    private static function urutkan(array $opsi, array $urut): array
    {
        $teks = array_column($opsi, 'html', 'k');

        return array_map(fn (int $i): array => ['k' => UrutanBeku::kode($i), 'html' => $teks[$urut[$i]] ?? ''], array_keys($urut));
    }
}
