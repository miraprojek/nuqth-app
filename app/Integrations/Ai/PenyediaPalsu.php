<?php

namespace App\Integrations\Ai;

use Illuminate\Support\Str;

/**
 * Penyedia AI luring & deterministik (D-128) untuk lokal, demo, dan seluruh tes otomatis — tidak pernah memanggil jaringan.
 *
 * Tes dapat memprogram jawaban berikutnya (`antre()`), mensimulasikan galat (`antre(HasilPenyedia::gagal('rate_limit'))`),
 * dan memeriksa apa yang dikirim (`panggilan()`) — mis. untuk memastikan PII sudah disamarkan.
 */
final class PenyediaPalsu implements PenyediaAi
{
    public const AYAT_CONTOH = 'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ';

    /** @var list<HasilPenyedia> */
    private static array $antrean = [];

    /** @var list<array{sistem: string, pesan: list<array{peran: string, isi: string}>, fitur: string}> */
    private static array $panggilan = [];

    public function __construct(private readonly string $model = 'nuqth-palsu-1') {}

    public static function antre(HasilPenyedia|string ...$hasil): void
    {
        foreach ($hasil as $h) {
            self::$antrean[] = is_string($h) ? new HasilPenyedia($h, HasilPenyedia::kiraToken($h), HasilPenyedia::kiraToken($h)) : $h;
        }
    }

    public static function reset(): void
    {
        self::$antrean = [];
        self::$panggilan = [];
    }

    /** @return list<array{sistem: string, pesan: list<array{peran: string, isi: string}>, fitur: string}> */
    public static function panggilan(): array
    {
        return self::$panggilan;
    }

    public function kode(): string
    {
        return 'fake';
    }

    public function nama(): string
    {
        return 'fake:'.$this->model;
    }

    public function kirim(string $sistem, array $pesan, int $maksToken, string $fitur = 'umum'): HasilPenyedia
    {
        self::$panggilan[] = ['sistem' => $sistem, 'pesan' => $pesan, 'fitur' => $fitur];

        if (self::$antrean !== []) {
            return array_shift(self::$antrean);
        }

        $pertanyaan = (string) (end($pesan)['isi'] ?? '');
        $teks = match ($fitur) {
            'bantuan' => $this->bantuan($sistem),
            'pemandu' => $this->pemandu($sistem),
            'tutor' => $this->tutor($pertanyaan),
            'esai' => $this->esai($sistem),
            default => 'Jawaban contoh dari penyedia palsu: '.Str::limit($pertanyaan, 120),
        };

        return new HasilPenyedia($teks, HasilPenyedia::kiraToken($sistem.$pertanyaan), HasilPenyedia::kiraToken($teks));
    }

    private function bantuan(string $sistem): string
    {
        if (preg_match('/^# (.+)\n(.+)/mu', $sistem, $m) === 1) {
            return "[YAKIN] Menurut artikel \"{$m[1]}\": ".Str::limit(trim($m[2]), 220);
        }

        return '[TIDAK_YAKIN] Maaf, kami belum menemukan jawaban pasti. Petugas akan membalas tiket Anda.';
    }

    /** Pemandu: sistem memuat daftar fitur relevan berformat "- [kunci] Judul — ringkasan"; pilih yang pertama. */
    private function pemandu(string $sistem): string
    {
        if (preg_match('/^- \[([a-z0-9_.:-]+)\] ([^—\n]+)/mu', $sistem, $m) === 1) {
            $judul = trim($m[2]);

            return "Anda dapat membuka menu **{$judul}**. Saya juga bisa menunjukkan letaknya di layar. [AKSI:buka:{$m[1]}] [AKSI:tur:{$m[1]}]";
        }

        return 'Maaf, saya belum menemukan menu yang sesuai dengan akses Anda. Coba tanyakan dengan kata lain atau buka Panduan & Contoh.';
    }

    /** Saran skor esai: selalu tiga perempat skor maksimal. */
    private function esai(string $sistem): string
    {
        $maks = preg_match('/Skor maksimal: ([\d.]+)/', $sistem, $m) === 1 ? (float) $m[1] : 0;

        return (string) json_encode(['skor' => round($maks * 0.75, 2), 'alasan' => 'Gagasan utama sudah tepat, penjelasan masih bisa dilengkapi.']);
    }

    private function tutor(string $pertanyaan): string
    {
        $topik = Str::limit(trim($pertanyaan), 80);

        return "Pertanyaan yang bagus tentang \"{$topik}\". Mari kita bahas pelan-pelan.\n\n"
            ."Sebagai pembuka, kita awali dengan basmalah:\n".self::AYAT_CONTOH."\n"
            ."Artinya: \"Dengan nama Allah Yang Maha Pengasih, Maha Penyayang.\"\n\n"
            .'Coba jelaskan kembali dengan kata-katamu sendiri, lalu tanyakan bagian yang masih membingungkan kepada ustadz pengampu.';
    }
}
