<?php

namespace App\Integrations\Ai;

use Illuminate\Http\Client\Response;

/**
 * Hasil satu panggilan penyedia AI. `teks` null = gagal; `galat` menentukan lama istirahat sirkuit (D-128).
 */
final readonly class HasilPenyedia
{
    public const RATE_LIMIT = 'rate_limit';

    public const KUOTA = 'kuota';

    public const KUNCI = 'kunci';

    public const JARINGAN = 'jaringan';

    public const SERVER = 'server';

    public function __construct(
        public ?string $teks,
        public int $tokenMasuk = 0,
        public int $tokenKeluar = 0,
        public ?string $galat = null,
    ) {}

    public static function gagal(string $galat): self
    {
        return new self(null, galat: $galat);
    }

    public function berhasil(): bool
    {
        return $this->teks !== null && trim($this->teks) !== '';
    }

    /** Klasifikasi galat HTTP penyedia. */
    public static function dariRespons(Response $res): self
    {
        $isi = mb_strtolower((string) $res->body());

        return self::gagal(match (true) {
            $res->status() === 429 && (str_contains($isi, 'quota') || str_contains($isi, 'insufficient')) => self::KUOTA,
            $res->status() === 429 => self::RATE_LIMIT,
            $res->status() === 402 => self::KUOTA,
            in_array($res->status(), [401, 403], true) => self::KUNCI,
            default => self::SERVER,
        });
    }

    /** Perkiraan kasar jumlah token (±4 karakter per token) bila penyedia tidak melaporkannya. */
    public static function kiraToken(string $teks): int
    {
        return (int) max(1, ceil(mb_strlen($teks) / 4));
    }
}
