<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KanalNotifikasi;
use App\Enums\PrioritasNotifikasi;
use App\Models\NotifikasiJenis;
use Illuminate\Validation\Rule;

/**
 * Ubah konfigurasi satu jenis notifikasi (aktif, kanal, prioritas, templat, bundel). R2: memengaruhi pesan ke wali.
 *
 * Input: notifikasi_jenis_id, aktif?, kanal?[], prioritas?, templat?, bundel_menit?
 */
final class SimpanJenisNotifikasi extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah jenis notifikasi';
    }

    public function permission(): string
    {
        return 'notifikasi.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'notifikasi_jenis_id' => ['required', 'integer', 'exists:notifikasi_jenis,id'],
            'aktif' => ['sometimes', 'boolean'],
            'kanal' => ['sometimes', 'array', 'min:1'],
            'kanal.*' => [Rule::enum(KanalNotifikasi::class)],
            'prioritas' => ['sometimes', Rule::enum(PrioritasNotifikasi::class)],
            'templat' => ['sometimes', 'string', 'min:5', 'max:2000'],
            'bundel_menit' => ['nullable', 'integer', 'between:5,1440'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = NotifikasiJenis::query()->findOrFail((int) $input['notifikasi_jenis_id']);
        $data = array_intersect_key($input, array_flip(['aktif', 'kanal', 'prioritas', 'templat', 'bundel_menit']));

        if (isset($data['kanal'])) {
            $data['kanal'] = array_values(array_unique($data['kanal']));
        }

        [$before, $after] = $this->ubahModel($jenis, $data);

        return ActionResult::ok(data: ['id' => $jenis->id], subject: $jenis, before: $before, after: $after,
            message: $after === [] ? 'Tidak ada perubahan.' : "Jenis notifikasi \"{$jenis->nama}\" diperbarui.");
    }
}
