<?php

namespace App\Actions\Kepegawaian;

use App\Accounting\Penggajian;
use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\GajiKomponen;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah komponen gaji (pendapatan/potongan; tetap, per hadir, atau persen basis poin) — D-084. R2.
 *
 * Input: id?, kode, nama, jenis (pendapatan|potongan), hitung (tetap|per_hadir|persen), akun_id?, kena_pajak?, is_aktif?, urutan?
 */
final class SimpanGajiKomponen extends Action
{
    use MengubahModel;

    private const KOLOM = ['kode', 'nama', 'jenis', 'hitung', 'akun_id', 'kena_pajak', 'is_aktif', 'urutan'];

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Simpan komponen gaji';
    }

    public function permission(): string
    {
        return 'gaji.kelola';
    }

    public function rules(array $input): array
    {
        $potongan = ($input['jenis'] ?? null) === 'potongan' && strtoupper((string) ($input['kode'] ?? '')) !== Penggajian::KODE_PPH21;

        return [
            'id' => ['nullable', 'integer', 'exists:gaji_komponen,id'],
            'kode' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_]+$/', Rule::notIn([Penggajian::KODE_HONOR, Penggajian::KODE_PINJAMAN]),
                Rule::unique('gaji_komponen', 'kode')->ignore(self::id($input, 'id'))],
            'nama' => ['required', 'string', 'max:100'],
            'jenis' => ['required', Rule::in(['pendapatan', 'potongan'])],
            'hitung' => ['required', Rule::in(['tetap', 'per_hadir', 'persen'])],
            'akun_id' => [$potongan ? 'required' : 'nullable', 'integer', Rule::exists('akun', 'id')->where('is_header', false)->where('is_aktif', true)],
            'kena_pajak' => ['sometimes', 'boolean'],
            'is_aktif' => ['sometimes', 'boolean'],
            'urutan' => ['nullable', 'integer', 'between:0,999'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(self::KOLOM));
        $data['kode'] = strtoupper((string) $data['kode']);
        $data['kena_pajak'] = (bool) ($input['kena_pajak'] ?? true);
        $data['is_aktif'] = (bool) ($input['is_aktif'] ?? true);
        $data['urutan'] = (int) ($input['urutan'] ?? 0);
        $id = self::id($input, 'id');

        if ($id === null) {
            $k = GajiKomponen::query()->create($data);

            return ActionResult::ok(data: ['id' => $k->id], subject: $k, before: [], after: $this->nilaiModel($k, self::KOLOM), message: "Komponen {$k->nama} ditambahkan.");
        }

        $k = GajiKomponen::query()->findOrFail($id);
        [$before, $after] = $this->ubahModel($k, $data);

        return ActionResult::ok(data: ['id' => $k->id], subject: $k, before: $before, after: $after, message: "Komponen {$k->nama} disimpan.");
    }
}
