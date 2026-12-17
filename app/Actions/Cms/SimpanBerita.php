<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Actions\Cms\Concerns\BerkasPublik;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusBerita;
use App\Models\Berita;
use App\Support\Publik\HtmlAman;
use Illuminate\Support\Str;

/**
 * Tambah/ubah berita (selalu sebagai draf bila baru; terbit lewat TerbitkanBerita). Isi HTML disaring allowlist. R1.
 *
 * Input: berita_id?, judul, ringkasan?, isi, foto_asli?
 */
final class SimpanBerita extends Action
{
    use BerkasPublik, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan berita';
    }

    public function permission(): string
    {
        return 'cms.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'berita_id' => ['nullable', 'integer', 'exists:berita,id'],
            'judul' => ['required', 'string', 'max:191'],
            'ringkasan' => ['nullable', 'string', 'max:300'],
            'isi' => ['required', 'string', 'max:60000'],
            'foto_asli' => ['nullable', 'string', 'max:255', $this->aturanFoto('galeri/asli')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = ['judul' => $input['judul'], 'ringkasan' => $input['ringkasan'] ?? null, 'isi' => HtmlAman::bersihkan((string) $input['isi'])];
        if (! empty($input['foto_asli'])) {
            $data['foto_asli'] = ltrim((string) $input['foto_asli'], '/');
        }

        if (isset($input['berita_id'])) {
            $b = Berita::query()->findOrFail((int) $input['berita_id']);
            $fotoBaru = isset($data['foto_asli']) && $data['foto_asli'] !== $b->foto_asli;
            [$before, $after] = $this->ubahModel($b, $data);
            if ($fotoBaru) {
                $this->olahSetelahCommit('berita', $b->id);
            }
            unset($before['isi'], $after['isi']);

            return ActionResult::ok(data: ['id' => $b->id, 'slug' => $b->slug], subject: $b, before: $before, after: $after, message: 'Berita diperbarui.');
        }

        $b = Berita::query()->create([...$data, 'slug' => self::slugUnik((string) $input['judul']), 'status' => StatusBerita::Draf, 'penulis_id' => $actor->userId]);
        if (isset($data['foto_asli'])) {
            $this->olahSetelahCommit('berita', $b->id);
        }

        return ActionResult::ok(data: ['id' => $b->id, 'slug' => $b->slug], subject: $b, before: [], after: ['judul' => $b->judul, 'status' => 'draf'], message: 'Draf berita disimpan.');
    }

    private static function slugUnik(string $judul): string
    {
        $dasar = Str::slug($judul) ?: 'berita';
        $slug = $dasar;
        $i = 2;

        while (Berita::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $dasar.'-'.$i++;
        }

        return $slug;
    }
}
