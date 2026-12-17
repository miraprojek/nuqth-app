<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Actions\Cms\Concerns\BerkasPublik;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\GaleriFoto;

/**
 * Tambah/ubah foto pendukung satu entri galeri (thumbnail layar detail publik, D-117). R1.
 *
 * Input: galeri_pondok_id, galeri_foto_id?, foto_asli (wajib saat tambah), keterangan?, urutan?
 */
final class SimpanFotoGaleri extends Action
{
    use BerkasPublik, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan foto pendukung galeri';
    }

    public function permission(): string
    {
        return 'cms.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'galeri_pondok_id' => ['required', 'integer', 'exists:galeri_pondok,id'],
            'galeri_foto_id' => ['nullable', 'integer', 'exists:galeri_foto,id'],
            'foto_asli' => [isset($input['galeri_foto_id']) ? 'nullable' : 'required', 'string', 'max:255', $this->aturanFoto('galeri/asli')],
            'keterangan' => ['nullable', 'string', 'max:200'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['keterangan', 'urutan']));
        if (! empty($input['foto_asli'])) {
            $data['foto_asli'] = ltrim((string) $input['foto_asli'], '/');
        }

        if (isset($input['galeri_foto_id'])) {
            $f = GaleriFoto::query()->where('galeri_pondok_id', (int) $input['galeri_pondok_id'])->findOrFail((int) $input['galeri_foto_id']);
            $fotoBaru = isset($data['foto_asli']) && $data['foto_asli'] !== $f->foto_asli;
            [$before, $after] = $this->ubahModel($f, $data);
            if ($fotoBaru) {
                $this->olahSetelahCommit('foto', $f->id);
            }

            return ActionResult::ok(data: ['id' => $f->id], subject: $f, before: $before, after: $after, message: 'Foto pendukung diperbarui.');
        }

        $f = GaleriFoto::query()->create([...$data, 'galeri_pondok_id' => (int) $input['galeri_pondok_id'],
            'urutan' => (int) ($input['urutan'] ?? ((int) GaleriFoto::query()->where('galeri_pondok_id', (int) $input['galeri_pondok_id'])->max('urutan') + 1))]);
        $this->olahSetelahCommit('foto', $f->id);

        return ActionResult::ok(data: ['id' => $f->id], subject: $f, before: [], after: ['galeri_pondok_id' => $f->galeri_pondok_id], message: 'Foto pendukung ditambahkan.');
    }
}
