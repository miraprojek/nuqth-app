<?php

namespace App\Support\Koperasi;

use App\Models\Produk;
use App\Models\StokMutasi;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya penulis stok & nilai persediaan koperasi (D-205). `nilai_stok` selalu sama dengan mutasi akun Persediaan;
 * `harga_pokok` hanya turunannya (dibulatkan ke bawah). Sisa pembulatan ikut keluar bersama unit terakhir, tidak hilang.
 * Pemanggil wajib mengunci produk lewat `kunci()` di dalam transaksi DB.
 */
final class Persediaan
{
    /**
     * Kunci baris produk urut id supaya dua transaksi serentak tidak saling menunggu.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Produk>
     */
    public static function kunci(array $ids): Collection
    {
        return Produk::query()->withoutGlobalScopes()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /** Nilai pokok bila `qty` unit keluar sekarang. */
    public static function nilaiKeluar(Produk $p, int $qty): int
    {
        return $qty >= $p->stok ? $p->nilai_stok : $qty * $p->harga_pokok;
    }

    /** @param  array{referensi_type?: string, referensi_id?: int, keterangan?: string|null}  $ref */
    public static function masuk(Produk $p, int $qty, int $nilai, string $jenis, string $tanggal, array $ref = []): StokMutasi
    {
        return self::catat($p, $qty, $nilai, $jenis, $tanggal, $ref);
    }

    /**
     * @param  array{referensi_type?: string, referensi_id?: int, keterangan?: string|null}  $ref
     * @param  int|null  $nilai  nilai pasti (pembatalan penerimaan); null = harga pokok saat ini
     *
     * @throws ValidationException
     */
    public static function keluar(Produk $p, int $qty, string $jenis, string $tanggal, array $ref = [], ?int $nilai = null): StokMutasi
    {
        $nilai ??= self::nilaiKeluar($p, $qty);

        if ($qty > $p->stok || $nilai > $p->nilai_stok || ($qty === $p->stok && $nilai !== $p->nilai_stok)) {
            throw ValidationException::withMessages(['item' => "Stok atau nilai {$p->nama} tidak cukup (sisa {$p->stok} {$p->satuan})."]);
        }

        return self::catat($p, -$qty, -$nilai, $jenis, $tanggal, $ref);
    }

    /**
     * Samakan stok dengan hitungan fisik; null bila tidak ada selisih.
     *
     * @param  array{referensi_type?: string, referensi_id?: int, keterangan?: string|null}  $ref
     */
    public static function sesuaikan(Produk $p, int $fisik, string $tanggal, array $ref = []): ?StokMutasi
    {
        $selisih = $fisik - $p->stok;

        return match (true) {
            $selisih > 0 => self::masuk($p, $selisih, $selisih * $p->harga_pokok, 'opname', $tanggal, $ref),
            $selisih < 0 => self::keluar($p, -$selisih, 'opname', $tanggal, $ref),
            default => null,
        };
    }

    /** @param  array{referensi_type?: string, referensi_id?: int, keterangan?: string|null}  $ref */
    private static function catat(Produk $p, int $qty, int $nilai, string $jenis, string $tanggal, array $ref): StokMutasi
    {
        $stok = $p->stok + $qty;
        $nilaiStok = $p->nilai_stok + $nilai;
        $p->forceFill(['stok' => $stok, 'nilai_stok' => $nilaiStok, 'harga_pokok' => $stok > 0 ? intdiv($nilaiStok, $stok) : $p->harga_pokok])->save();

        return StokMutasi::query()->create([
            'produk_id' => $p->id, 'tanggal' => $tanggal, 'jenis' => $jenis, 'qty' => $qty,
            'harga_pokok' => $qty === 0 ? 0 : intdiv(abs($nilai), abs($qty)), 'nilai' => $nilai, ...$ref,
        ]);
    }
}
