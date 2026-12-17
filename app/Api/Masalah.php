<?php

namespace App\Api;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Respons galat REST API v1 berformat RFC 9457 Problem Details (`application/problem+json`, D-120).
 *
 * `type` menunjuk ke penjelasan kode di dokumentasi API (`/docs/api#masalah-{kode}`); `kode` adalah
 * anggota ekstensi yang stabil untuk dibaca mesin. Detail teknis exception tidak pernah dikirim.
 */
final class Masalah
{
    /** @var array<string, array{0: int, 1: string}> kode => [status, judul] */
    public const DAFTAR = [
        'tidak_terautentikasi' => [401, 'Token API tidak valid, dicabut, atau kedaluwarsa.'],
        'akun_nonaktif' => [403, 'Akun pemilik token nonaktif.'],
        'ip_ditolak' => [403, 'Alamat IP ini tidak diizinkan untuk token tersebut.'],
        'skop_kurang' => [403, 'Token tidak memiliki skop yang dibutuhkan.'],
        'tidak_berizin' => [403, 'Pemilik token tidak memiliki izin untuk tindakan ini.'],
        'tidak_ditemukan' => [404, 'Data tidak ditemukan.'],
        'metode_tidak_didukung' => [405, 'Metode HTTP tidak didukung untuk alamat ini.'],
        'konflik' => [409, 'Permintaan dengan kunci idempotensi yang sama sedang diproses.'],
        'validasi' => [422, 'Data yang dikirim tidak valid.'],
        'ditolak' => [422, 'Tindakan ditolak oleh aturan pondok.'],
        'kunci_dipakai_ulang' => [422, 'Idempotency-Key sudah dipakai untuk permintaan yang berbeda.'],
        'kunci_idempotensi_wajib' => [428, 'Header Idempotency-Key wajib untuk permintaan ini.'],
        'terlalu_banyak' => [429, 'Terlalu banyak permintaan. Coba lagi sebentar lagi.'],
        'galat_server' => [500, 'Terjadi kesalahan di server.'],
    ];

    /**
     * @param  array<string, mixed>  $tambahan  anggota ekstensi (mis. `errors`, `skop_dibutuhkan`)
     */
    public static function respons(string $kode, ?string $detail = null, array $tambahan = [], ?int $status = null): JsonResponse
    {
        [$bawaanStatus, $judul] = self::DAFTAR[$kode] ?? [500, 'Terjadi kesalahan.'];
        $status ??= $bawaanStatus;

        $badan = array_filter([
            'type' => url('/docs/api').'#masalah-'.$kode,
            'title' => $judul,
            'status' => $status,
            'detail' => $detail,
            'instance' => request()->getRequestUri(),
            'kode' => $kode,
        ], fn (mixed $v): bool => $v !== null) + $tambahan;

        return new JsonResponse($badan, $status, ['Content-Type' => 'application/problem+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function dariException(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof ValidationException => self::respons('validasi', 'Periksa kolom yang ditandai di `errors`.', ['errors' => $e->errors()]),
            $e instanceof AuthenticationException => self::respons('tidak_terautentikasi', 'Kirim header `Authorization: Bearer <token>` yang masih berlaku.'),
            $e instanceof AuthorizationException => self::respons('tidak_berizin', $e->getMessage() !== '' && $e->getMessage() !== 'This action is unauthorized.' ? $e->getMessage() : null),
            $e instanceof ModelNotFoundException => self::respons('tidak_ditemukan'),
            $e instanceof ThrottleRequestsException => self::respons('terlalu_banyak', null, [], 429)->withHeaders(array_filter($e->getHeaders(), 'is_scalar')),
            $e instanceof HttpExceptionInterface => self::dariStatusHttp($e),
            default => self::respons('galat_server', config('app.debug') ? $e->getMessage() : null),
        };
    }

    private static function dariStatusHttp(HttpExceptionInterface $e): JsonResponse
    {
        $kode = match ($e->getStatusCode()) {
            401 => 'tidak_terautentikasi',
            403 => 'tidak_berizin',
            404 => 'tidak_ditemukan',
            405 => 'metode_tidak_didukung',
            409 => 'konflik',
            422 => 'validasi',
            429 => 'terlalu_banyak',
            default => 'galat_server',
        };

        return self::respons($kode, null, [], $e->getStatusCode());
    }
}
