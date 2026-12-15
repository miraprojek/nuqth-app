<?php

namespace App\Actions\Keuangan;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Dana;
use App\Enums\StatusDokumen;
use App\Models\KampanyeDonasi;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah kampanye penggalangan donasi (target, periode, dana tanpa/dengan pembatasan — ISAK 35). R1.
 *
 * Input: id?, kode, nama, deskripsi?, target?, dana, mulai, selesai?, status? (aktif|selesai)
 */
final class SimpanKampanyeDonasi extends Action
{
    use MengubahModel;

    private const KOLOM = ['kode', 'nama', 'deskripsi', 'target', 'dana', 'mulai', 'selesai', 'status'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan kampanye donasi';
    }

    public function permission(): string
    {
        return 'donasi.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', 'exists:kampanye_donasi,id'],
            'kode' => ['required', 'string', 'max:20', Rule::unique('kampanye_donasi', 'kode')->ignore(self::id($input, 'id'))],
            'nama' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'target' => ['nullable', 'integer', 'min:0'],
            'dana' => ['required', Rule::enum(Dana::class)],
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'status' => ['nullable', Rule::in(['aktif', 'selesai'])],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(self::KOLOM));
        $data['target'] = (int) ($input['target'] ?? 0);
        $data['status'] = StatusDokumen::from((string) ($input['status'] ?? 'aktif'));
        $id = self::id($input, 'id');

        if ($id === null) {
            $k = KampanyeDonasi::query()->create($data);

            return ActionResult::ok(data: ['id' => $k->id], subject: $k, before: [], after: $this->nilaiModel($k, self::KOLOM), message: "Kampanye {$k->nama} dibuat.");
        }

        $k = KampanyeDonasi::query()->findOrFail($id);
        [$before, $after] = $this->ubahModel($k, $data);

        return ActionResult::ok(data: ['id' => $k->id], subject: $k, before: $before, after: $after, message: "Kampanye {$k->nama} disimpan.");
    }
}
