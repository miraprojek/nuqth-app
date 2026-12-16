<?php

namespace App\Actions\Spmb;

use App\Models\SpmbDokumen;
use App\Models\SpmbPendaftar;
use Closure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Berkas pendaftar di disk privat `local`. Controller publik menaruh unggahan di `spmb/masuk/` (nama acak); Action
 * memvalidasi path itu lalu memindahkannya ke `spmb/<id pendaftar>/`. Tidak pernah memakai disk `public`.
 */
trait BerkasSpmb
{
    /** Aturan: path berkas masuk yang sah (folder masuk, ada, MIME & ukuran diizinkan). */
    protected function aturanBerkasMasuk(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $disk = Storage::disk('local');

            if (! is_string($value) || ! str_starts_with($value, 'spmb/masuk/') || str_contains($value, '..') || ! $disk->exists($value)) {
                $fail('Berkas tidak ditemukan. Unggah ulang.');

                return;
            }

            if (! in_array($disk->mimeType($value), ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) {
                $fail('Berkas harus PDF, JPG, PNG, atau WebP.');
            }

            if ($disk->size($value) > 5 * 1024 * 1024) {
                $fail('Ukuran berkas maksimal 5 MB.');
            }
        };
    }

    protected function simpanBerkas(SpmbPendaftar $p, string $jenis, string $pathMasuk, ?string $namaAsli = null): SpmbDokumen
    {
        $disk = Storage::disk('local');
        $ext = strtolower(pathinfo($pathMasuk, PATHINFO_EXTENSION) ?: 'bin');
        $tujuan = "spmb/{$p->id}/{$jenis}-".Str::random(16).'.'.$ext;
        $mime = (string) $disk->mimeType($pathMasuk);
        $ukuran = (int) $disk->size($pathMasuk);
        $disk->move($pathMasuk, $tujuan);

        // Berkas lama jenis yang sama diarsipkan (soft delete); riwayat tetap ada.
        $p->dokumen()->where('jenis', $jenis)->get()->each->delete();

        return $p->dokumen()->create([
            'jenis' => $jenis, 'path' => $tujuan, 'nama_asli' => $namaAsli !== null ? Str::limit($namaAsli, 180, '') : null,
            'mime' => $mime, 'ukuran' => $ukuran, 'status' => 'menunggu',
        ]);
    }
}
