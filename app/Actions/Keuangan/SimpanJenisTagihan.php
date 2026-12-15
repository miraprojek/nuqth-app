<?php

namespace App\Actions\Keuangan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Dana;
use App\Enums\KategoriTagihan;
use App\Enums\TipeAkun;
use App\Models\Akun;
use App\Models\TagihanJenis;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tambah/ubah jenis tagihan (SPP/syahriah, makan, asrama, daftar ulang, kitab, seragam, kegiatan) beserta
 * akun pendapatan & dananya (SPEC §6.11). Mengubah nominal tidak mengubah tagihan yang sudah terbit. R2.
 *
 * Input: id?, unit_id?, kode, nama, kategori, akun_pendapatan_id, dana, nominal_bawaan, periodik, jatuh_tempo_hari, is_aktif?
 */
final class SimpanJenisTagihan extends Action
{
    use CakupanUnit, MengubahModel;

    private const KOLOM = ['unit_id', 'kode', 'nama', 'kategori', 'akun_pendapatan_id', 'dana', 'nominal_bawaan', 'periodik', 'jatuh_tempo_hari', 'is_aktif'];

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Simpan jenis tagihan';
    }

    public function permission(): string
    {
        return 'tagihan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, TagihanJenis::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        $unitId = self::id($input, 'unit_id');

        return [
            'id' => ['nullable', 'integer', 'exists:tagihan_jenis,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'kode' => ['required', 'string', 'max:20', 'alpha_dash',
                Rule::unique('tagihan_jenis', 'kode')->where(fn ($q) => $unitId === null ? $q->whereNull('unit_id') : $q->where('unit_id', $unitId))->ignore(self::id($input, 'id'))],
            'nama' => ['required', 'string', 'max:120'],
            'kategori' => ['required', Rule::enum(KategoriTagihan::class)],
            'akun_pendapatan_id' => ['required', 'integer', 'exists:akun,id'],
            'dana' => ['required', Rule::enum(Dana::class)],
            'nominal_bawaan' => ['required', 'integer', 'between:0,1000000000'],
            'periodik' => ['required', Rule::in(['bulanan', 'sekali'])],
            'jatuh_tempo_hari' => ['required', 'integer', 'between:1,28'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $akun = Akun::query()->findOrFail((int) $input['akun_pendapatan_id']);

        if ($akun->tipe !== TipeAkun::Pendapatan || $akun->is_header || $akun->normal_balance !== 'kredit') {
            throw ValidationException::withMessages(['akun_pendapatan_id' => 'Pilih akun pendapatan (bukan header/kontra).']);
        }

        $data = array_intersect_key($input, array_flip(self::KOLOM));
        $data['unit_id'] = $input['unit_id'] ?? null;
        $data['is_aktif'] = (bool) ($input['is_aktif'] ?? true);
        $id = self::id($input, 'id');

        if ($id === null) {
            $jenis = TagihanJenis::query()->create($data);

            return ActionResult::ok(data: ['id' => $jenis->id], subject: $jenis, before: [], after: $this->nilaiModel($jenis, self::KOLOM), message: "Jenis tagihan {$jenis->nama} ditambahkan.");
        }

        $jenis = TagihanJenis::query()->withoutGlobalScopes(['unit'])->findOrFail($id);
        [$before, $after] = $this->ubahModel($jenis, $data);

        return ActionResult::ok(data: ['id' => $jenis->id], subject: $jenis, before: $before, after: $after, message: "Jenis tagihan {$jenis->nama} disimpan.");
    }
}
