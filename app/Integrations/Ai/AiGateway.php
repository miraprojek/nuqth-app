<?php

namespace App\Integrations\Ai;

use App\Models\KbArtikel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Gerbang AI Pusat Bantuan (D-099). Alur: cari artikel KB paling cocok (skor tumpang-tindih kata) → bila penyedia
 * LLM diatur & sirkuit tertutup: kirim pertanyaan yang SUDAH disaring PII + kutipan KB → jawaban model; gagal 3×
 * berturut-turut membuka sirkuit 5 menit dan jatuh ke jawaban KB. Penanda yakin/tidak yakin: model wajib membuka
 * jawaban dengan [YAKIN]/[TIDAK_YAKIN]; jawaban KB yakin bila skor ≥ `bantuan.ambang_yakin`.
 */
class AiGateway
{
    private const SIRKUIT = 'ai-gateway:gagal';

    private const KATA_UMUM = ['yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'apa', 'bagaimana', 'cara', 'saya', 'ini', 'itu', 'dengan', 'atau',
        'ada', 'bisa', 'tidak', 'apakah', 'kapan', 'mohon', 'tolong', 'pak', 'bu', 'ustadz', 'anak', 'kami', 'kenapa', 'mengapa', 'sudah', 'belum', 'akan'];

    public function penyedia(): ?PenyediaAi
    {
        $kunci = (string) config('services.ai.api_key');
        $model = (string) config('services.ai.model');
        $url = (string) config('services.ai.base_url');

        if ($kunci === '') {
            return null;
        }

        return match (config('services.ai.driver')) {
            'openai' => new OpenAiKompatibel($kunci, $model ?: 'gpt-4o-mini', $url ?: 'https://api.openai.com/v1'),
            'anthropic' => new Anthropic($kunci, $model ?: 'claude-haiku-5-5', $url ?: 'https://api.anthropic.com'),
            'gemini' => new Gemini($kunci, $model ?: 'gemini-2.0-flash', $url ?: 'https://generativelanguage.googleapis.com/v1beta'),
            default => null,
        };
    }

    /** @param  list<string>  $namaDiketahui */
    public function jawabBantuan(string $pertanyaan, array $namaDiketahui = []): JawabanAi
    {
        [$artikel, $skor] = $this->cariArtikel($pertanyaan);
        $penyedia = $this->penyedia();

        if ($penyedia !== null && (int) Cache::get(self::SIRKUIT, 0) < 3) {
            $filter = new FilterPii;
            $aman = $filter->samarkan($pertanyaan, $namaDiketahui);
            $teks = $penyedia->jawab($this->sistem($artikel), $aman);

            if ($teks !== null) {
                Cache::forget(self::SIRKUIT);
                $yakin = str_starts_with(ltrim($teks), '[YAKIN]');
                $bersih = trim((string) preg_replace('/^\s*\[(YAKIN|TIDAK_YAKIN)\]\s*/u', '', $teks));

                return new JawabanAi($filter->pulihkan($bersih), $yakin, $penyedia->nama(), $artikel?->id, $skor);
            }

            Cache::put(self::SIRKUIT, (int) Cache::get(self::SIRKUIT, 0) + 1, now()->addMinutes(5));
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
            $judul = self::kata($a->judul.' '.$a->kata_kunci);
            $isi = self::kata($a->isi);
            $cocokJudul = count(array_intersect($kata, $judul));
            $cocokIsi = count(array_intersect($kata, $isi));
            $skor = (2 * $cocokJudul + $cocokIsi) / (3 * count($kata));

            if ($skor > $skorTerbaik) {
                [$terbaik, $skorTerbaik] = [$a, $skor];
            }
        });

        return [$terbaik, round($skorTerbaik, 3)];
    }

    /** @return list<string> */
    private static function kata(string $teks): array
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
