<?php

namespace App\Actions\Komunikasi\Perpustakaan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PerpustakaanEksemplar;
use App\Models\PerpustakaanPinjam;
use Illuminate\Support\Carbon;

/**
 * Sirkulasi pinjam via barcode eksemplar. Batas pinjaman aktif & lama pinjam dari pengaturan; peminjam dengan
 * denda belum lunas ditolak. R1. Input: barcode, santri_id | user_id, tanggal?
 */
final class PinjamBuku extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Pinjam buku';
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
            'santri_id' => ['required_without:user_id', 'nullable', 'integer', 'exists:santri,id'],
            'user_id' => ['required_without:santri_id', 'nullable', 'integer', 'exists:users,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $e = PerpustakaanEksemplar::query()->with('buku')->where('barcode', strtoupper(trim((string) $input['barcode'])))->lockForUpdate()->first();

        if ($e === null) {
            return ActionResult::rejected('Barcode eksemplar tidak dikenal.');
        }

        if ($e->status !== 'tersedia') {
            return ActionResult::rejected("Eksemplar {$e->barcode} sedang tidak tersedia.");
        }

        $kolom = isset($input['santri_id']) ? 'santri_id' : 'user_id';
        $peminjam = (int) $input[$kolom];
        $aktif = PerpustakaanPinjam::query()->where($kolom, $peminjam)->whereNull('tanggal_kembali')->count();
        $maks = (int) pengaturan('perpustakaan.maks_pinjam', 3);

        if ($aktif >= $maks) {
            return ActionResult::rejected("Batas pinjaman {$maks} buku tercapai. Kembalikan dulu buku sebelumnya.");
        }

        if (PerpustakaanPinjam::query()->where($kolom, $peminjam)->where('status_denda', 'belum')->exists()) {
            return ActionResult::rejected('Masih ada denda keterlambatan yang belum dibayar.');
        }

        $tanggal = Carbon::parse($input['tanggal'] ?? today()->toDateString());
        $p = PerpustakaanPinjam::query()->create([
            'perpustakaan_eksemplar_id' => $e->id, $kolom => $peminjam, 'tanggal_pinjam' => $tanggal->toDateString(),
            'jatuh_tempo' => $tanggal->copy()->addDays((int) pengaturan('perpustakaan.lama_pinjam_hari', 7))->toDateString(), 'status_denda' => 'nihil',
        ]);
        $e->forceFill(['status' => 'dipinjam'])->save();

        return ActionResult::ok(data: ['id' => $p->id, 'jatuh_tempo' => $p->jatuh_tempo->toDateString()], subject: $p, before: [],
            after: ['barcode' => $e->barcode, $kolom => $peminjam, 'jatuh_tempo' => $p->jatuh_tempo->toDateString()],
            message: "\"{$e->buku->judul}\" dipinjam, kembali paling lambat ".$p->jatuh_tempo->translatedFormat('j F Y').'.');
    }
}
