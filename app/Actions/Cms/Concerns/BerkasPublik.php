<?php

namespace App\Actions\Cms\Concerns;

use App\Jobs\OlahVarianGaleri;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Validasi path unggahan disk `public` dan penjadwalan pembuatan varian setelah commit (D-117). */
trait BerkasPublik
{
    /** Aturan path berkas asli: hanya di folder yang diizinkan, ada di disk `public`, berformat gambar. */
    protected function aturanFoto(string $folder): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($folder): void {
            $path = is_string($value) ? ltrim($value, '/') : '';

            if (preg_match('~^'.preg_quote($folder, '~').'/[A-Za-z0-9._\-/]+\.(jpe?g|png|webp)$~i', $path) !== 1 || str_contains($path, '..')) {
                $fail('Berkas foto tidak valid (JPG, PNG, atau WebP hasil unggahan).');

                return;
            }

            if (! Storage::disk('public')->exists($path)) {
                $fail('Berkas foto tidak ditemukan. Unggah ulang foto.');
            }
        };
    }

    /** Buat varian setelah transaksi selesai; tidak berjalan saat dry_run (transaksi di-rollback). */
    protected function olahSetelahCommit(string $jenis, int $id): void
    {
        DB::afterCommit(fn () => OlahVarianGaleri::dispatchSync($jenis, $id));
    }
}
