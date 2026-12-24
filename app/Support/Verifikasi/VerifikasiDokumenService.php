<?php

namespace App\Support\Verifikasi;

use App\Enums\JenisDokumenVerifikasi;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\TipeRombel;
use App\Models\DokumenVerifikasi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Mesin QR verifikasi dokumen terpadu (Tahap 12D-1, D-164).
 *
 * Kode: `{PREFIKS}.{tahun}-{sem}.{12 hex acak}.{6 hex HMAC}` — tanpa NISN/nama agar URL tidak memuat data pribadi;
 * HMAC menolak kode karangan sebelum menyentuh DB. Isi dokumen hanya disimpan sebagai SHA-256 payload kanonik,
 * dan tiap baris ditandatangani HMAC (`kode|payload_hash`) sehingga baris yang diubah langsung di DB tidak lagi sah.
 */
final class VerifikasiDokumenService
{
    /** Kunci metadata yang boleh tampil di halaman publik. Kunci lain (nilai, NIK, alamat, HP, tunggakan) ditolak. */
    public const METADATA_PUBLIK = ['lembaga', 'pemilik', 'nis', 'cakupan', 'kelas'];

    public const SUBJEK = ['santri', 'kelas', 'unit', 'alumni', 'surat'];

    /** Kode aplikasi KM lama (`KM-XXXX-XXXX`): tanpa HMAC di kodenya, jadi sah hanya bila tanda tangan barisnya cocok (D-189). */
    private const POLA_LEGACY = '/^KM-[A-Z0-9]{4}-[A-Z0-9]{4}$/';

    /** Rapikan kode dari URL/QR (prefiks huruf besar, sisanya huruf kecil); null bila bentuknya salah atau HMAC-nya palsu. */
    public function normalkan(string $kode): ?string
    {
        if (self::legacy($kode)) {
            return strtoupper(trim($kode));
        }

        $bagian = explode('.', trim($kode));

        if (count($bagian) !== 4) {
            return null;
        }

        $kode = strtoupper($bagian[0]).'.'.$bagian[1].'.'.strtolower($bagian[2]).'.'.strtolower($bagian[3]);

        if (preg_match(self::pola(), $kode, $m) !== 1) {
            return null;
        }

        return hash_equals($this->segel("{$m[1]}.{$m[2]}.{$m[3]}"), $m[4]) ? $kode : null;
    }

    public static function legacy(string $kode): bool
    {
        return preg_match(self::POLA_LEGACY, strtoupper(trim($kode))) === 1;
    }

    /** Prefiks sah diturunkan dari enum, jadi jenis dokumen baru cukup menambah case. */
    private static function pola(): string
    {
        $prefiks = array_unique(array_map(fn (JenisDokumenVerifikasi $j): string => $j->prefiks(), JenisDokumenVerifikasi::cases()));

        return '/^('.implode('|', $prefiks).')\.(\d{4}-[12])\.([0-9a-f]{12})\.([0-9a-f]{6})$/';
    }

    public function buatKode(JenisDokumenVerifikasi $jenis, string $tahunSemester): string
    {
        if (preg_match('/^\d{4}-[12]$/', $tahunSemester) !== 1) {
            throw new InvalidArgumentException('Format tahun-semester harus YYYY-1 atau YYYY-2.');
        }

        $badan = $jenis->prefiks().'.'.$tahunSemester.'.'.bin2hex(random_bytes(6));

        return $badan.'.'.$this->segel($badan);
    }

    /**
     * SHA-256 atas JSON kanonik (kunci diurutkan rekursif) — urutan kunci tidak mengubah sidik.
     *
     * @param  array<mixed>  $payload
     */
    public function sidik(array $payload): string
    {
        return hash('sha256', (string) json_encode(self::kanonik($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    public function tandaTangan(string $kode, string $payloadHash): string
    {
        return hash_hmac('sha256', "dokumen-baris|{$kode}|{$payloadHash}", (string) config('app.key'));
    }

    /** Cari catatan sah-bentuk untuk halaman publik; null bila kode palsu, tidak ada, atau tanda tangan baris tidak cocok. */
    public function cari(string $kode): ?DokumenVerifikasi
    {
        $kode = $this->normalkan($kode);

        if ($kode === null) {
            return null;
        }

        $dok = DokumenVerifikasi::query()->withoutGlobalScopes()->withTrashed()->with('unit')->where('kode', $kode)->first();

        if ($dok === null || (self::legacy($kode) && $dok->jenis_dokumen !== JenisDokumenVerifikasi::PotensiKm) || ! hash_equals($this->tandaTangan($dok->kode, $dok->payload_hash), $dok->tanda_tangan)) {
            return null;
        }

        return $dok;
    }

    /**
     * Terbitkan (idempoten): payload sama & masih SAH → kode lama; berbeda → baris baru, yang lama DIGANTI.
     *
     * @param  array{jenis: JenisDokumenVerifikasi, jalur?: TipeRombel|null, unit_id: int|null, subjek_type: string, subjek_id: int,
     *     periode_label: string, tahun_semester: string, nomor_dokumen?: string|null, final?: bool, payload: array<mixed>,
     *     metadata?: array<string, string|null>, kode_lama?: string|null}  $data  `kode_lama` = kode aplikasi KM lama yang dipertahankan
     */
    public function terbitkan(array $data, ?int $userId = null): DokumenVerifikasi
    {
        if (! in_array($data['subjek_type'], self::SUBJEK, true)) {
            throw new InvalidArgumentException("Subjek dokumen tidak dikenal: {$data['subjek_type']}.");
        }

        $metadata = $this->saringMetadata($data['metadata'] ?? []);
        $hash = $this->sidik($data['payload']);
        $final = (bool) ($data['final'] ?? false);

        return DB::transaction(function () use ($data, $metadata, $hash, $final, $userId): DokumenVerifikasi {
            $lama = DokumenVerifikasi::query()->withoutGlobalScopes()
                ->where('jenis_dokumen', $data['jenis']->value)
                ->where('subjek_type', $data['subjek_type'])
                ->where('subjek_id', $data['subjek_id'])
                ->where('periode_label', $data['periode_label'])
                ->where('status', StatusDokumenVerifikasi::Sah->value)
                ->lockForUpdate()
                ->first();

            if ($lama !== null && $lama->payload_hash === $hash && $lama->final === $final) {
                return $lama;
            }

            $kode = $this->pakaiKodeLama($data) ?? $this->buatKode($data['jenis'], $data['tahun_semester']);
            $baru = DokumenVerifikasi::query()->create([
                'kode' => $kode,
                'jenis_dokumen' => $data['jenis'],
                'jalur' => $data['jalur'] ?? null,
                'unit_id' => $data['unit_id'],
                'subjek_type' => $data['subjek_type'],
                'subjek_id' => $data['subjek_id'],
                'nomor_dokumen' => $data['nomor_dokumen'] ?? null,
                'periode_label' => $data['periode_label'],
                'payload_hash' => $hash,
                'tanda_tangan' => $this->tandaTangan($kode, $hash),
                'final' => $final,
                'status' => StatusDokumenVerifikasi::Sah,
                'metadata_publik_json' => $metadata,
                'diterbitkan_oleh' => $userId,
                'diterbitkan_at' => now(),
            ]);

            $lama?->fill(['status' => StatusDokumenVerifikasi::Diganti, 'diganti_oleh_id' => $baru->id])->save();

            return $baru;
        });
    }

    /** @param  array<string, mixed>  $data */
    private function pakaiKodeLama(array $data): ?string
    {
        $kode = strtoupper(trim((string) ($data['kode_lama'] ?? '')));

        if ($kode === '') {
            return null;
        }

        if ($data['jenis'] !== JenisDokumenVerifikasi::PotensiKm || ! self::legacy($kode)) {
            throw new InvalidArgumentException('Kode lama hanya berlaku untuk laporan KM berformat KM-XXXX-XXXX.');
        }

        return DokumenVerifikasi::query()->withoutGlobalScopes()->withTrashed()->where('kode', $kode)->exists() ? null : $kode;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>
     */
    public function saringMetadata(array $metadata): array
    {
        $asing = array_diff(array_keys($metadata), self::METADATA_PUBLIK);

        if ($asing !== []) {
            throw new InvalidArgumentException('Metadata publik tidak diizinkan: '.implode(', ', $asing).'.');
        }

        if (isset($metadata['nis']) && ! str_contains((string) $metadata['nis'], '•')) {
            throw new InvalidArgumentException('NIS di halaman publik wajib disamarkan.');
        }

        $hasil = [];

        foreach ($metadata as $k => $v) {
            if ($v !== null && $v !== '') {
                $hasil[$k] = Str::limit((string) $v, 120, '');
            }
        }

        return $hasil;
    }

    /** "Ahmad Fauzi Ramadhan" → "Ahmad F. R." — nama tersamar untuk halaman publik. */
    public static function samarkanNama(string $nama): string
    {
        $kata = preg_split('/\s+/u', trim($nama), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($kata === []) {
            return '';
        }

        $depan = array_shift($kata);

        return trim($depan.' '.implode(' ', array_map(fn (string $k): string => mb_strtoupper(mb_substr($k, 0, 1)).'.', $kata)));
    }

    /** "2026001" → "2•••": hanya karakter pertama, tanpa membocorkan panjang NIS. */
    public static function samarkanNis(string $nis): string
    {
        return mb_substr(trim($nis), 0, 1).'•••';
    }

    private function segel(string $badan): string
    {
        return substr(hash_hmac('sha256', "dokumen|{$badan}", (string) config('app.key')), 0, 6);
    }

    private static function kanonik(mixed $nilai): mixed
    {
        if (! is_array($nilai)) {
            return $nilai;
        }

        if (! array_is_list($nilai)) {
            ksort($nilai);
        }

        return array_map(self::kanonik(...), $nilai);
    }
}
