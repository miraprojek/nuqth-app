<?php

namespace App\Actions\Komunikasi\Perpustakaan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PerpustakaanBuku;
use App\Models\PerpustakaanEksemplar;

/** Tambah N eksemplar fisik dengan barcode otomatis `B{id buku 5 digit}-{urut 3 digit}`. R1. Input: perpustakaan_buku_id, jumlah, lokasi_rak? */
final class TambahEksemplar extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tambah eksemplar';
    }

    public function permission(): string
    {
        return 'perpustakaan.kelola';
    }

    public function feature(): string
    {
        return 'perpustakaan';
    }

    public function rules(array $input): array
    {
        return [
            'perpustakaan_buku_id' => ['required', 'integer', 'exists:perpustakaan_buku,id'],
            'jumlah' => ['required', 'integer', 'between:1,100'],
            'lokasi_rak' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $buku = PerpustakaanBuku::query()->lockForUpdate()->findOrFail((int) $input['perpustakaan_buku_id']);
        $urut = PerpustakaanEksemplar::query()->withTrashed()->where('perpustakaan_buku_id', $buku->id)->count();
        $barcode = [];

        for ($i = 1; $i <= (int) $input['jumlah']; $i++) {
            $kode = sprintf('B%05d-%03d', $buku->id, $urut + $i);
            PerpustakaanEksemplar::query()->create(['perpustakaan_buku_id' => $buku->id, 'barcode' => $kode, 'lokasi_rak' => $input['lokasi_rak'] ?? null,
                'kondisi' => 'baik', 'status' => 'tersedia']);
            $barcode[] = $kode;
        }

        return ActionResult::ok(data: ['barcode' => $barcode], subject: $buku, before: [], after: ['eksemplar_baru' => count($barcode)],
            message: count($barcode).' eksemplar ditambahkan.');
    }
}
