<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPoin;
use App\Enums\TingkatPelanggaran;
use App\Models\KategoriPoin;
use Illuminate\Validation\Rule;

/**
 * Mengubah kategori poin. Poin yang sudah tercatat tidak ikut berubah (poin disalin saat pencatatan). R1.
 *
 * Input: id, nama?, tingkat?, poin?, is_aktif?.
 */
final class UbahKategoriPoin extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah kategori poin';
    }

    public function permission(): string
    {
        return 'bk.kategori';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, KategoriPoin::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:pelanggaran_kategori,id,deleted_at,NULL'],
            'nama' => ['sometimes', 'string', 'max:150'],
            'tingkat' => ['sometimes', 'nullable', Rule::enum(TingkatPelanggaran::class)],
            'poin' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kategori = KategoriPoin::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);
        $data = collect($input)->only(['nama', 'tingkat', 'poin', 'is_aktif'])->all();

        if ($kategori->jenis === JenisPoin::Prestasi) {
            unset($data['tingkat']);
        }

        [$before, $after] = $this->ubahModel($kategori, $data);

        return ActionResult::ok(
            data: ['id' => $kategori->id],
            subject: $kategori,
            before: $before,
            after: $after,
            message: $after === [] ? 'Tidak ada perubahan.' : "Kategori {$kategori->nama} diperbarui.",
        );
    }
}
