<?php

namespace App\Actions\Keuangan;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\TipeAkun;
use App\Models\Akun;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tambah/ubah akun pada bagan akun (SPEC §6.11). Tipe & saldo normal akun yang sudah dipakai jurnal
 * tidak dapat diubah; akun bertanda kode sistem tidak dapat dinonaktifkan. R2.
 *
 * Input: id?, kode, nama, tipe, normal_balance?, parent_id?, is_header?, jenis_kas? (tunai|bank), kelompok_arus_kas?, is_aktif?, keterangan?
 */
final class SimpanAkun extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Simpan akun bagan akun';
    }

    public function permission(): string
    {
        return 'keuangan.akun';
    }

    public function rules(array $input): array
    {
        $id = self::id($input, 'id');

        return [
            'id' => ['nullable', 'integer', 'exists:akun,id'],
            'kode' => ['required', 'string', 'max:20', 'regex:/^[0-9.]+$/', Rule::unique('akun', 'kode')->ignore($id)],
            'nama' => ['required', 'string', 'max:150'],
            'tipe' => ['required', Rule::enum(TipeAkun::class)],
            'normal_balance' => ['nullable', Rule::in(['debit', 'kredit'])],
            'parent_id' => ['nullable', 'integer', 'exists:akun,id', Rule::notIn(array_filter([$id]))],
            'is_header' => ['sometimes', 'boolean'],
            'jenis_kas' => ['nullable', Rule::in(['tunai', 'bank'])],
            'kelompok_arus_kas' => ['nullable', Rule::in(['operasi', 'investasi', 'pendanaan'])],
            'is_aktif' => ['sometimes', 'boolean'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tipe = TipeAkun::from((string) $input['tipe']);
        $jenisKas = $input['jenis_kas'] ?? null;

        if ($jenisKas !== null && $tipe !== TipeAkun::Aset) {
            throw ValidationException::withMessages(['jenis_kas' => 'Hanya akun aset yang dapat menjadi akun kas/bank.']);
        }

        $data = [
            'kode' => trim((string) $input['kode']),
            'nama' => trim((string) $input['nama']),
            'tipe' => $tipe,
            'normal_balance' => $input['normal_balance'] ?? $tipe->normalBawaan(),
            'parent_id' => $input['parent_id'] ?? null,
            'is_header' => (bool) ($input['is_header'] ?? false),
            'is_kas_bank' => $jenisKas !== null,
            'jenis_kas' => $jenisKas,
            'kelompok_arus_kas' => $jenisKas !== null ? null : ($input['kelompok_arus_kas'] ?? $tipe->arusKasBawaan()),
            'is_aktif' => (bool) ($input['is_aktif'] ?? true),
            'keterangan' => $input['keterangan'] ?? null,
        ];

        $id = self::id($input, 'id');

        if ($id === null) {
            $akun = Akun::query()->create($data);

            return ActionResult::ok(data: ['id' => $akun->id], subject: $akun, before: [], after: $this->nilaiModel($akun, array_keys($data)), message: "Akun {$akun->label()} ditambahkan.");
        }

        $akun = Akun::query()->findOrFail($id);
        $dipakai = DB::table('jurnal_baris')->where('akun_id', $akun->id)->exists();

        if ($dipakai && ($akun->tipe !== $tipe || $akun->normal_balance !== $data['normal_balance'] || $akun->is_header !== $data['is_header'])) {
            throw ValidationException::withMessages(['tipe' => 'Akun sudah dipakai jurnal: tipe, saldo normal, dan status header tidak dapat diubah.']);
        }

        if ($akun->kode_sistem !== null && ! $data['is_aktif']) {
            throw ValidationException::withMessages(['is_aktif' => 'Akun sistem dipakai posting otomatis dan tidak dapat dinonaktifkan.']);
        }

        [$before, $after] = $this->ubahModel($akun, $data);

        return ActionResult::ok(data: ['id' => $akun->id], subject: $akun, before: $before, after: $after, message: "Akun {$akun->label()} disimpan.");
    }
}
