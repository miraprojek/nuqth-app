<?php

namespace App\Actions\Kurikulum;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\TipeRombel;
use App\Models\BidangStudi;
use Illuminate\Validation\Rule;

/**
 * Bidang studi TMI / kelompok mapel Kurikulum Merdeka beserta total SKS-nya (Tahap 12B, D-140). R1.
 *
 * Input: bidang_studi_id? (kosong = baru), kode, nama, nama_arab?, jalur, fase?, sks_biasa?, sks_intensif?, urutan?.
 */
final class SimpanBidangStudi extends Action
{
    use MengubahModel;

    private const KOLOM = ['kode', 'nama', 'nama_arab', 'jalur', 'fase', 'sks_biasa', 'sks_intensif', 'urutan'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan bidang studi';
    }

    public function permission(): string
    {
        return 'silabus.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'bidang_studi_id' => ['nullable', 'integer', Rule::exists('bidang_studi', 'id')->whereNull('deleted_at')],
            'kode' => ['required', 'string', 'max:20', Rule::unique('bidang_studi', 'kode')->ignore(self::id($input, 'bidang_studi_id'))],
            'nama' => ['required', 'string', 'max:120'],
            'nama_arab' => ['nullable', 'string', 'max:120'],
            'jalur' => ['required', Rule::enum(TipeRombel::class)],
            'fase' => ['nullable', 'string', 'max:20'],
            'sks_biasa' => ['nullable', 'integer', 'between:0,400'],
            'sks_intensif' => ['nullable', 'integer', 'between:0,400'],
            'urutan' => ['nullable', 'integer', 'between:0,999'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = ['urutan' => 0];

        foreach (self::KOLOM as $kolom) {
            $data[$kolom] = $input[$kolom] ?? $data[$kolom] ?? null;
        }

        $bidang = isset($input['bidang_studi_id']) ? BidangStudi::query()->findOrFail($input['bidang_studi_id']) : new BidangStudi;
        $baru = ! $bidang->exists;
        [$before, $after] = $this->ubahModel($bidang, $data);

        return ActionResult::ok(
            data: ['id' => $bidang->id],
            subject: $after === [] ? null : $bidang,
            before: $baru ? [] : $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
            message: "Bidang studi {$bidang->nama} tersimpan.",
        );
    }
}
