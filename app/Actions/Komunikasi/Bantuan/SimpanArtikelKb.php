<?php

namespace App\Actions\Komunikasi\Bantuan;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KbArtikel;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Tambah/ubah artikel basis pengetahuan. R1. Input: kb_artikel_id?, judul, kategori, isi, kata_kunci?, terbit? */
final class SimpanArtikelKb extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan artikel bantuan';
    }

    public function permission(): string
    {
        return 'tiket.kb';
    }

    public function rules(array $input): array
    {
        return [
            'kb_artikel_id' => ['nullable', 'integer', 'exists:kb_artikel,id'],
            'judul' => ['required', 'string', 'max:191'],
            'kategori' => ['required', Rule::in(array_keys(AjukanTiket::KATEGORI))],
            'isi' => ['required', 'string', 'max:20000'],
            'kata_kunci' => ['nullable', 'string', 'max:255'],
            'terbit' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['judul', 'kategori', 'isi', 'kata_kunci', 'terbit']));

        if (isset($input['kb_artikel_id'])) {
            $a = KbArtikel::query()->findOrFail((int) $input['kb_artikel_id']);
            [$before, $after] = $this->ubahModel($a, $data);

            return ActionResult::ok(data: ['id' => $a->id], subject: $a, before: $before, after: $after, message: 'Artikel diperbarui.');
        }

        $slug = Str::slug($input['judul']);
        $dasar = $slug;
        $i = 1;
        while (KbArtikel::query()->withTrashed()->where('slug', $slug)->exists()) {
            $slug = $dasar.'-'.(++$i);
        }

        $a = KbArtikel::query()->create([...$data, 'slug' => $slug, 'terbit' => (bool) ($input['terbit'] ?? true)]);

        return ActionResult::ok(data: ['id' => $a->id], subject: $a, before: [], after: ['judul' => $a->judul, 'kategori' => $a->kategori], message: 'Artikel ditambahkan.');
    }
}
