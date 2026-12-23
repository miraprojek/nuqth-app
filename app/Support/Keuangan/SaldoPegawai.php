<?php

namespace App\Support\Keuangan;

use App\Enums\StatusDokumen;
use App\Models\KoperasiShu;
use App\Models\Pegawai;
use App\Models\RewardPegawai;
use App\Models\SaldoPegawaiMutasi;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/** Saldo belanja pegawai (D-216): saldo = mutasi terakhir, ditulis di bawah kunci baris pegawai. Jumlah seluruh saldo sama dengan akun 2108. */
final class SaldoPegawai
{
    /** @param  bool  $kunci  baca nilai terbaru di dalam transaksi (bukan snapshot-nya), sebelum memutuskan atau menulis */
    public static function saldo(int $pegawaiId, bool $kunci = false): int
    {
        return (int) (SaldoPegawaiMutasi::query()->where('pegawai_id', $pegawaiId)->when($kunci, fn ($q) => $q->lockForUpdate())->orderByDesc('id')->value('saldo_setelah') ?? 0);
    }

    /**
     * Kunci baris pegawai urut id; wajib sebelum `mutasi()`.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Pegawai>
     */
    public static function kunci(array $ids): Collection
    {
        return Pegawai::query()->withoutGlobalScopes()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * @param  int  $jumlah  + masuk, − keluar
     *
     * @throws ValidationException
     */
    public static function mutasi(int $pegawaiId, string $tanggal, string $jenis, int $jumlah, string $refType, int $refId, ?int $jurnalId): SaldoPegawaiMutasi
    {
        $setelah = self::saldo($pegawaiId, true) + $jumlah;

        if ($setelah < 0) {
            throw ValidationException::withMessages(['pegawai_id' => 'Saldo pegawai tidak cukup.']);
        }

        return SaldoPegawaiMutasi::query()->create(['pegawai_id' => $pegawaiId, 'tanggal' => $tanggal, 'jenis' => $jenis, 'jumlah' => $jumlah, 'saldo_setelah' => $setelah,
            'referensi_type' => $refType, 'referensi_id' => $refId, 'jurnal_id' => $jurnalId]);
    }

    /** Sisa pos insentif sebuah SHU setelah reward yang disetujui dan yang masih menunggu; `$kunci` di dalam Action. */
    public static function sisaInsentif(KoperasiShu $shu, ?int $kecuali = null, bool $kunci = false): int
    {
        return $shu->alokasi['insentif']['nominal'] - (int) RewardPegawai::query()->withoutGlobalScopes(['unit'])->where('koperasi_shu_id', $shu->id)
            ->whereIn('status', [StatusDokumen::Menunggu->value, StatusDokumen::Disetujui->value])->when($kecuali !== null, fn ($q) => $q->whereKeyNot($kecuali))->when($kunci, fn ($q) => $q->lockForUpdate())->sum('total');
    }
}
