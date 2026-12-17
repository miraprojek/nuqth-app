<?php

namespace App\Http\Middleware\Api;

use App\Api\Masalah;
use App\Models\TokenApi;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header `Idempotency-Key` (SPEC §12, D-121). `idempoten:wajib` dipasang pada POST yang membuat
 * transaksi/uang/notifikasi: tanpa header → 428. Pada POST/PATCH lain header bersifat opsional.
 *
 * Kunci yang sama + permintaan identik → respons tersimpan diputar ulang (`Idempotency-Replayed: true`);
 * kunci sama + isi berbeda → 422; permintaan pertama masih berjalan → 409. Respons 5xx tidak disimpan
 * (boleh dicoba ulang). Kunci berlaku per token selama `nuqth.api.idempotensi_jam`.
 */
final class Idempoten
{
    public function handle(Request $request, Closure $next, string $mode = 'opsional'): Response
    {
        $kunci = trim((string) $request->header('Idempotency-Key', ''));
        $token = $request->attributes->get('token_api');

        if (! in_array($request->method(), ['POST', 'PATCH'], true) || ! $token instanceof TokenApi) {
            return $next($request);
        }

        if ($kunci === '') {
            return $mode === 'wajib'
                ? Masalah::respons('kunci_idempotensi_wajib', 'Kirim header `Idempotency-Key` berisi string unik (mis. UUID) per transaksi.')
                : $next($request);
        }

        if (mb_strlen($kunci) > 255 || preg_match('/^[\x21-\x7E]+$/', $kunci) !== 1) {
            return Masalah::respons('validasi', 'Idempotency-Key harus 1–255 karakter ASCII tanpa spasi.', ['errors' => ['Idempotency-Key' => ['Format kunci tidak valid.']]]);
        }

        $hash = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent().'|'.http_build_query($request->query()));
        $tabel = DB::table('api_idempotensi');
        $tabel->where('kedaluwarsa_pada', '<', now())->where('personal_access_token_id', $token->id)->where('kunci', $kunci)->delete();

        try {
            $id = $tabel->insertGetId([
                'personal_access_token_id' => $token->id, 'kunci' => $kunci, 'metode' => $request->method(),
                'jalur' => mb_substr($request->path(), 0, 255), 'hash_permintaan' => $hash, 'status' => 'proses',
                'kedaluwarsa_pada' => now()->addHours((int) config('nuqth.api.idempotensi_jam', 24)), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->ulang($token, $kunci, $hash);
        }

        try {
            $respons = $next($request);
        } catch (\Throwable $e) {
            DB::table('api_idempotensi')->where('id', $id)->delete();

            throw $e;
        }

        if ($respons->getStatusCode() >= 500) {
            DB::table('api_idempotensi')->where('id', $id)->delete();
        } else {
            DB::table('api_idempotensi')->where('id', $id)->update([
                'status' => 'selesai', 'kode_respons' => $respons->getStatusCode(), 'badan_respons' => (string) $respons->getContent(), 'updated_at' => now(),
            ]);
        }

        return $respons;
    }

    private function ulang(TokenApi $token, string $kunci, string $hash): Response
    {
        $baris = DB::table('api_idempotensi')->where('personal_access_token_id', $token->id)->where('kunci', $kunci)->first();

        if ($baris === null) {
            return Masalah::respons('konflik', 'Coba kirim ulang permintaan.');
        }

        if ($baris->hash_permintaan !== $hash) {
            return Masalah::respons('kunci_dipakai_ulang', 'Gunakan Idempotency-Key baru untuk permintaan yang berbeda.');
        }

        if ($baris->status !== 'selesai') {
            return Masalah::respons('konflik');
        }

        $status = (int) $baris->kode_respons;

        return new JsonResponse(json_decode((string) $baris->badan_respons, true), $status, [
            'Content-Type' => $status >= 400 ? 'application/problem+json' : 'application/json',
            'Idempotency-Replayed' => 'true',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
