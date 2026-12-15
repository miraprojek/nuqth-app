<?php

namespace App\Actions\Komunikasi\Perpustakaan;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PerpustakaanBuku;
use Illuminate\Validation\Rule;

/** Tambah/ubah judul katalog (opsional berkas PDF digital di disk privat). R1. */
final class SimpanBuku extends Action
{
    use MengubahModel;

    public const KOLOM = ['perpustakaan_kategori_id', 'judul', 'pengarang', 'penerbit', 'tahun_terbit', 'isbn', 'bahasa', 'sinopsis', 'berkas_digital', 'unit_id'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan buku';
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
            'perpustakaan_buku_id' => ['nullable', 'integer', 'exists:perpustakaan_buku,id'],
            'perpustakaan_kategori_id' => ['nullable', 'integer', 'exists:perpustakaan_kategori,id'],
            'judul' => ['required', 'string', 'max:255'],
            'pengarang' => ['nullable', 'string', 'max:191'],
            'penerbit' => ['nullable', 'string', 'max:150'],
            'tahun_terbit' => ['nullable', 'integer', 'between:1000,'.((int) date('Y') + 1)],
            'isbn' => ['nullable', 'string', 'max:20', 'regex:/^[0-9Xx\-]{10,20}$/'],
            'bahasa' => ['nullable', Rule::in(['id', 'ar', 'en'])],
            'sinopsis' => ['nullable', 'string', 'max:5000'],
            'berkas_digital' => ['nullable', 'string', 'max:255'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(self::KOLOM));

        if (isset($input['perpustakaan_buku_id'])) {
            $b = PerpustakaanBuku::query()->findOrFail((int) $input['perpustakaan_buku_id']);
            [$before, $after] = $this->ubahModel($b, $data);

            return ActionResult::ok(data: ['id' => $b->id], subject: $b, before: $before, after: $after, message: 'Data buku diperbarui.');
        }

        $b = PerpustakaanBuku::query()->create([...$data, 'bahasa' => $data['bahasa'] ?? 'id']);

        return ActionResult::ok(data: ['id' => $b->id], subject: $b, before: [], after: ['judul' => $b->judul], message: 'Buku ditambahkan ke katalog.');
    }
}
