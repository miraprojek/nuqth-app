<?php

namespace App\Actions\Spmb;

use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SpmbGelombang;
use App\Models\SpmbKomponenTes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menambah/mengubah gelombang SPMB: rentang buka–tutup, kuota, biaya, jalur (kuota per jalur), dan komponen tes
 * berbobot (total bobot 100). Komponen yang sudah bernilai tidak boleh dihapus. R1.
 *
 * Input: spmb_gelombang_id?, unit_id, tahun_ajaran_id?, nama, buka, tutup, pengumuman_pada?, kuota?, biaya_daftar?,
 *        tagihan_jenis_id?, biaya_daftar_ulang?, keterangan?, is_aktif?, jalur[{spmb_jalur_id, kuota?}],
 *        komponen[{kode, nama, bobot, nilai_minimal?}].
 */
final class SimpanGelombang extends AksiSpmb
{
    use MengubahModel;

    private const KOLOM = ['unit_id', 'tahun_ajaran_id', 'nama', 'buka', 'tutup', 'pengumuman_pada', 'kuota', 'biaya_daftar',
        'tagihan_jenis_id', 'biaya_daftar_ulang', 'keterangan', 'is_aktif'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan gelombang SPMB';
    }

    public function permission(): string
    {
        return 'spmb.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input) && $this->bolehGelombang($actor, self::id($input, 'spmb_gelombang_id'));
    }

    public function rules(array $input): array
    {
        return [
            'spmb_gelombang_id' => ['nullable', 'integer', Rule::exists('spmb_gelombang', 'id')->whereNull('deleted_at')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'tahun_ajaran_id' => ['nullable', 'integer', 'exists:tahun_ajaran,id'],
            'nama' => ['required', 'string', 'max:100'],
            'buka' => ['required', 'date'],
            'tutup' => ['required', 'date', 'after_or_equal:buka'],
            'pengumuman_pada' => ['nullable', 'date', 'after_or_equal:buka'],
            'kuota' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'biaya_daftar' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'tagihan_jenis_id' => ['nullable', 'integer', Rule::exists('tagihan_jenis', 'id')->whereNull('deleted_at')],
            'biaya_daftar_ulang' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'is_aktif' => ['nullable', 'boolean'],
            'jalur' => ['required', 'array', 'min:1'],
            'jalur.*.spmb_jalur_id' => ['required', 'integer', 'distinct', Rule::exists('spmb_jalur', 'id')->whereNull('deleted_at')],
            'jalur.*.kuota' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'komponen' => ['nullable', 'array', 'max:10'],
            'komponen.*.kode' => ['required', 'string', 'max:30', 'distinct', 'regex:/^[a-z0-9_]+$/'],
            'komponen.*.nama' => ['required', 'string', 'max:100'],
            'komponen.*.bobot' => ['required', 'integer', 'min:1', 'max:100'],
            'komponen.*.nilai_minimal' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $komponen = array_values((array) ($input['komponen'] ?? []));

        if ($komponen !== [] && array_sum(array_map(fn (array $k): int => (int) $k['bobot'], $komponen)) !== 100) {
            throw ValidationException::withMessages(['komponen' => 'Total bobot komponen tes harus 100.']);
        }

        $g = isset($input['spmb_gelombang_id']) ? SpmbGelombang::query()->findOrFail((int) $input['spmb_gelombang_id']) : new SpmbGelombang;
        $before = $g->exists ? [...$this->nilaiModel($g, self::KOLOM), 'komponen' => $g->komponen()->pluck('bobot', 'kode')->all()] : [];

        $data = [];
        foreach (self::KOLOM as $k) {
            $data[$k] = $input[$k] ?? null;
        }
        $data['biaya_daftar'] = (int) ($input['biaya_daftar'] ?? 0);
        $data['is_aktif'] = (bool) ($input['is_aktif'] ?? true);
        $g->fill($data)->save();

        $g->jalur()->sync(collect((array) $input['jalur'])->mapWithKeys(fn (array $j): array => [(int) $j['spmb_jalur_id'] => ['kuota' => $j['kuota'] ?? null]])->all());

        $kodeBaru = array_map(fn (array $k): string => (string) $k['kode'], $komponen);
        $dihapus = $g->komponen()->whereNotIn('kode', $kodeBaru)->get();
        foreach ($dihapus as $k) {
            if ($k->getConnection()->table('spmb_nilai')->where('spmb_komponen_tes_id', $k->id)->exists()) {
                throw ValidationException::withMessages(['komponen' => "Komponen {$k->nama} sudah bernilai dan tidak dapat dihapus."]);
            }
            $k->delete();
        }

        foreach ($komponen as $i => $k) {
            SpmbKomponenTes::query()->updateOrCreate(['spmb_gelombang_id' => $g->id, 'kode' => $k['kode']],
                ['nama' => $k['nama'], 'bobot' => (int) $k['bobot'], 'nilai_minimal' => $k['nilai_minimal'] ?? null, 'urutan' => $i + 1]);
        }

        return ActionResult::ok(data: ['id' => $g->id], subject: $g, before: $before,
            after: [...$this->nilaiModel($g, self::KOLOM), 'jalur' => array_column((array) $input['jalur'], 'spmb_jalur_id'), 'komponen' => array_combine($kodeBaru, array_column($komponen, 'bobot'))],
            message: "Gelombang {$g->nama} disimpan.");
    }
}
