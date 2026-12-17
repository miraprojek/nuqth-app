<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Api\Masalah;
use App\Models\TokenApi;
use App\Support\AksesUnit;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Dasar controller REST API v1 (D-120). Controller tidak berisi aturan bisnis: baca lewat query
 * ber-global-scope (cakupan unit ikut Actor token), tulis lewat ActionRunner (izin → validasi → audit).
 *
 * Amplop sukses: `{"data": …}` (+ `meta`/`links` untuk koleksi berkursor). Galat: RFC 9457 (`App\Api\Masalah`).
 */
abstract class ApiController
{
    protected function actor(Request $request): Actor
    {
        $actor = $request->attributes->get('actor');

        if (! $actor instanceof Actor) {
            throw new LogicException('Actor API belum dipasang (middleware api.token).');
        }

        return $actor;
    }

    /** Izin efektif token (pemilik ∩ skop); 403 bila tidak punya. */
    protected function wajibIzin(Request $request, string ...$izin): void
    {
        foreach ($izin as $i) {
            if ($this->actor($request)->can($i)) {
                return;
            }
        }

        abort(403);
    }

    /**
     * Jalankan Action lewat ActionRunner. `?dry_run=1` → pratinjau tanpa menyimpan (status 200).
     *
     * @param  array<string, mixed>  $input
     * @param  (Closure(ActionResult): array<string, mixed>)|null  $format  bentuk `data` respons (default: data Action)
     */
    protected function jalankan(Request $request, Action $action, array $input, ?Closure $format = null, int $status = 201): JsonResponse
    {
        $dryRun = $request->boolean('dry_run');
        $hasil = app(ActionRunner::class)->run($action, $this->actor($request), $input, $dryRun);

        if ($hasil->status === ResultStatus::Rejected || $hasil->status === ResultStatus::Error) {
            return Masalah::respons('ditolak', $hasil->message);
        }

        if ($hasil->status === ResultStatus::PendingApproval) {
            return new JsonResponse(['data' => null, 'pesan' => $hasil->message, 'persetujuan' => $hasil->approval], 202);
        }

        $data = $format !== null && ! $dryRun ? $format($hasil) : (is_array($hasil->data) ? $hasil->data : ['hasil' => $hasil->data]);

        return new JsonResponse(array_filter([
            'data' => $data,
            'pesan' => $hasil->message,
            'dry_run' => $dryRun ?: null,
            'peringatan' => $hasil->warnings ?: null,
        ], fn (mixed $v): bool => $v !== null), $dryRun ? 200 : $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Koleksi berkursor (SPEC §12): `?per_page=` (1–100, bawaan 25) & `?cursor=`.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  sudah diurutkan dengan kolom unik terakhir (mis. id)
     * @param  Closure(TModel): array<string, mixed>  $format
     */
    protected function koleksi(Request $request, Builder $query, Closure $format): JsonResponse
    {
        $maks = (int) config('nuqth.api.per_halaman_maks', 100);
        $mentah = $request->query('per_page');

        if ($mentah !== null && (! is_string($mentah) || ! ctype_digit($mentah) || (int) $mentah < 1 || (int) $mentah > $maks)) {
            throw ValidationException::withMessages(['per_page' => "per_page harus bilangan 1–{$maks}."]);
        }

        $perHalaman = $mentah === null ? 25 : (int) $mentah;

        if ($request->filled('cursor') && ! is_string($request->query('cursor'))) {
            throw ValidationException::withMessages(['cursor' => 'Kursor tidak valid.']);
        }

        $halaman = $query->cursorPaginate($perHalaman)->withQueryString();

        return $this->json([
            'data' => array_map($format, $halaman->items()),
            'meta' => ['per_page' => $perHalaman, 'next_cursor' => $halaman->nextCursor()?->encode(), 'prev_cursor' => $halaman->previousCursor()?->encode()],
            'links' => ['next' => $halaman->nextPageUrl(), 'prev' => $halaman->previousPageUrl()],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function satu(array $data): JsonResponse
    {
        return $this->json(['data' => $data]);
    }

    /**
     * @param  array<string, mixed>  $badan
     */
    protected function json(array $badan, int $status = 200): JsonResponse
    {
        return new JsonResponse($badan, $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Nilai `filter[nama]` sebagai bilangan bulat, atau null. */
    protected function filterId(Request $request, string $nama): ?int
    {
        $v = $request->input("filter.{$nama}");

        if ($v === null || $v === '') {
            return null;
        }

        if (! is_numeric($v)) {
            throw ValidationException::withMessages(["filter.{$nama}" => 'Harus berupa angka.']);
        }

        return (int) $v;
    }

    protected function filterTeks(Request $request, string $nama): ?string
    {
        $v = $request->input("filter.{$nama}");

        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }

    /**
     * Batasi kueri model yang tidak memakai global scope unit ke cakupan unit Actor (D-015).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function batasiUnit(Request $request, Builder $query, string $kolom, bool $termasukNull = false): Builder
    {
        $ids = AksesUnit::ids($this->actor($request));

        if ($ids === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($kolom, $ids, $termasukNull): void {
            $q->whereIn($kolom, $ids);
            if ($termasukNull) {
                $q->orWhereNull($kolom);
            }
        });
    }

    /** Apakah token boleh melihat kontak wali utuh (skop sensitif + izin pemilik). */
    protected function bolehKontak(Request $request): bool
    {
        $token = $request->attributes->get('token_api');

        $boleh = $token instanceof TokenApi && $token->can('wali:read_contact') && $this->actor($request)->can('wali.view');

        if ($boleh) {
            // Skop sensitif opsional yang benar-benar dipakai ikut dicatat di audit oleh PeriksaSkop.
            $request->attributes->set('skop_sensitif_dipakai', ['wali:read_contact']);
        }

        return $boleh;
    }

    /** Nilai `filter[nama]` tanggal Y-m-d, atau null. */
    protected function filterTanggal(Request $request, string $nama): ?CarbonImmutable
    {
        $v = $request->input("filter.{$nama}");

        if ($v === null || $v === '') {
            return null;
        }

        if (! is_string($v) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) !== 1 || ! strtotime($v)) {
            throw ValidationException::withMessages(["filter.{$nama}" => 'Format tanggal Y-m-d.']);
        }

        return CarbonImmutable::parse($v);
    }

    protected function cari(Request $request): ?string
    {
        $v = $request->query('search');

        return is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, 100) : null;
    }
}
