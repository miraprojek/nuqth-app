<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Actions\Cms\Concerns\BerkasPublik;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KategoriGaleri;
use App\Enums\SlotPublik;
use App\Filament\Support\IkonGaris;
use App\Models\GaleriPondok;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah entri Galeri Pondok yang tampil di Portal Publik (D-117): judul singkat, kategori, slot (hero/unggulan/
 * umum), urutan, deskripsi, keunggulan 3×2, dan foto. Bila foto berganti, varian WebP dibuat setelah commit dan
 * cache beranda publik dilupakan (listener BersihkanCachePublik). R1.
 *
 * Input: galeri_pondok_id?, judul, judul_singkat, subjudul_singkat?, kategori, slot_publik, urutan?, deskripsi?,
 *        keunggulan? (list {ikon, judul, teks}), spmb_jalur_id?, foto_asli (wajib saat tambah), alt_teks?, is_tayang?, terbit_pada?, unit_id?
 */
final class SimpanGaleriPondok extends Action
{
    use BerkasPublik, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan galeri pondok';
    }

    public function permission(): string
    {
        return 'cms.kelola';
    }

    public function rules(array $input): array
    {
        $ubah = isset($input['galeri_pondok_id']);

        return [
            'galeri_pondok_id' => ['nullable', 'integer', 'exists:galeri_pondok,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'judul' => ['required', 'string', 'max:150'],
            'judul_singkat' => ['required', 'string', 'max:40'],
            'subjudul_singkat' => ['nullable', 'string', 'max:80'],
            'kategori' => ['required', Rule::enum(KategoriGaleri::class)],
            'slot_publik' => ['required', Rule::enum(SlotPublik::class)],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'keunggulan' => ['nullable', 'array', 'max:6'],
            'keunggulan.*.ikon' => ['nullable', Rule::in(array_keys(IkonGaris::PETA))],
            'keunggulan.*.judul' => ['required', 'string', 'max:60'],
            'keunggulan.*.teks' => ['nullable', 'string', 'max:160'],
            'spmb_jalur_id' => ['nullable', 'integer', Rule::exists('spmb_jalur', 'id')->whereNull('deleted_at')],
            'foto_asli' => [$ubah ? 'nullable' : 'required', 'string', 'max:255', $this->aturanFoto('galeri/asli')],
            'alt_teks' => ['nullable', 'string', 'max:200'],
            'is_tayang' => ['nullable', 'boolean'],
            'terbit_pada' => ['nullable', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['unit_id', 'judul', 'judul_singkat', 'subjudul_singkat', 'kategori', 'slot_publik', 'urutan', 'deskripsi',
            'spmb_jalur_id', 'alt_teks', 'terbit_pada']));
        $data['keunggulan'] = array_key_exists('keunggulan', $input) ? array_values(array_map(fn (array $k): array => [
            'ikon' => $k['ikon'] ?? 'centang', 'judul' => (string) $k['judul'], 'teks' => (string) ($k['teks'] ?? ''),
        ], (array) $input['keunggulan'])) : null;
        if (! array_key_exists('keunggulan', $input)) {
            unset($data['keunggulan']);
        }
        if (array_key_exists('is_tayang', $input)) {
            $data['is_tayang'] = (bool) $input['is_tayang'];
        }
        if (! empty($input['foto_asli'])) {
            $data['foto_asli'] = ltrim((string) $input['foto_asli'], '/');
        }

        if (isset($input['galeri_pondok_id'])) {
            $g = GaleriPondok::query()->findOrFail((int) $input['galeri_pondok_id']);
            $fotoBaru = isset($data['foto_asli']) && $data['foto_asli'] !== $g->foto_asli;
            [$before, $after] = $this->ubahModel($g, $data);

            if ($fotoBaru) {
                $this->olahSetelahCommit('galeri', $g->id);
            }

            return ActionResult::ok(data: ['id' => $g->id, 'slug' => $g->slug], subject: $g, before: $before, after: $after,
                message: $fotoBaru ? 'Galeri diperbarui; foto baru sedang diolah.' : 'Galeri diperbarui.');
        }

        $g = GaleriPondok::query()->create([
            ...$data,
            'slug' => self::slugUnik((string) $input['judul']),
            'urutan' => (int) ($input['urutan'] ?? ((int) GaleriPondok::query()->where('slot_publik', $input['slot_publik'])->max('urutan') + 1)),
            'is_tayang' => (bool) ($input['is_tayang'] ?? true),
        ]);
        $this->olahSetelahCommit('galeri', $g->id);

        return ActionResult::ok(data: ['id' => $g->id, 'slug' => $g->slug], subject: $g, before: [],
            after: ['judul' => $g->judul, 'slot_publik' => $g->slot_publik->value, 'kategori' => $g->kategori->value], message: 'Foto galeri ditambahkan.');
    }

    public static function slugUnik(string $judul): string
    {
        $dasar = Str::slug($judul) ?: 'galeri';
        $slug = $dasar;
        $i = 2;

        while (GaleriPondok::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $dasar.'-'.$i++;
        }

        return $slug;
    }
}
