<?php

namespace App\Actions\Komunikasi\Perpustakaan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KondisiBarang;
use App\Models\PerpustakaanEksemplar;
use App\Models\PerpustakaanPinjam;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Pengembalian via barcode. Denda otomatis = hari terlambat × `perpustakaan.denda_per_hari` (integer rupiah);
 * hari libur tidak dikecualikan (aturan sederhana, D-101). Kondisi rusak berat/hilang → eksemplar tidak tersedia. R1.
 * Input: barcode, tanggal?, kondisi?
 */
final class KembalikanBuku extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kembalikan buku';
    }

    public function permission(): string
    {
        return 'perpustakaan.sirkulasi';
    }

    public function feature(): string
    {
        return 'perpustakaan';
    }

    public function rules(array $input): array
    {
        return [
            'barcode' => ['required', 'string', 'max:30'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'kondisi' => ['nullable', Rule::enum(KondisiBarang::class)],
        ];
    }

    /** @return array{0: int, 1: int} [hari terlambat, denda rupiah] */
    public static function hitungDenda(Carbon $jatuhTempo, Carbon $kembali): array
    {
        $telat = max(0, (int) $jatuhTempo->copy()->startOfDay()->diffInDays($kembali->copy()->startOfDay(), false));

        return [$telat, $telat * (int) pengaturan('perpustakaan.denda_per_hari', 500)];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $e = PerpustakaanEksemplar::query()->where('barcode', strtoupper(trim((string) $input['barcode'])))->lockForUpdate()->first();
        $p = $e === null ? null : PerpustakaanPinjam::query()->where('perpustakaan_eksemplar_id', $e->id)->whereNull('tanggal_kembali')->lockForUpdate()->first();

        if ($e === null || $p === null) {
            return ActionResult::rejected('Tidak ada pinjaman aktif untuk barcode ini.');
        }

        $kembali = Carbon::parse($input['tanggal'] ?? today()->toDateString());

        if ($kembali->lt($p->tanggal_pinjam)) {
            return ActionResult::rejected('Tanggal kembali sebelum tanggal pinjam.');
        }

        [$telat, $denda] = self::hitungDenda($p->jatuh_tempo, $kembali);
        $p->forceFill(['tanggal_kembali' => $kembali->toDateString(), 'hari_terlambat' => $telat, 'denda' => $denda, 'status_denda' => $denda > 0 ? 'belum' : 'nihil'])->save();

        $kondisi = KondisiBarang::tryFrom((string) ($input['kondisi'] ?? '')) ?? KondisiBarang::Baik;
        $e->forceFill(['kondisi' => $kondisi->value, 'status' => in_array($kondisi, [KondisiBarang::RusakBerat, KondisiBarang::Hilang], true) ? 'tidak_tersedia' : 'tersedia'])->save();

        return ActionResult::ok(data: ['id' => $p->id, 'hari_terlambat' => $telat, 'denda' => $denda], subject: $p, before: ['tanggal_kembali' => null],
            after: ['tanggal_kembali' => $kembali->toDateString(), 'hari_terlambat' => $telat, 'denda' => $denda],
            message: $denda > 0 ? "Terlambat {$telat} hari, denda Rp ".number_format($denda, 0, ',', '.').'.' : 'Buku dikembalikan tepat waktu.');
    }
}
