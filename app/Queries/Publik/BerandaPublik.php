<?php

namespace App\Queries\Publik;

use App\Enums\KategoriGaleri;
use App\Enums\SlotPublik;
use App\Models\Berita;
use App\Models\GaleriPondok;
use App\Models\SpmbGelombang;
use App\Models\Unit;
use App\Support\FeatureFlags;
use App\Support\Publik\AsetPublik;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Data Portal Publik dari Galeri Pondok & CMS (D-117), di-cache dengan kunci berversi `publik:versi`.
 * Versi dinaikkan listener BersihkanCachePublik setiap Action `cms.*`/`spmb.*` berhasil, sehingga foto yang
 * diganti admin langsung tampil. Slot yang kosong diisi konten cadangan lokal (config/nuqth_publik.php).
 * Hasil berupa array polos (aman diserialisasi), tidak memuat data pribadi.
 */
final class BerandaPublik
{
    public const TTL = 3600;

    /** @return array{hero: list<array<string, mixed>>, unggulan: list<array<string, mixed>>, berita: list<array<string, mixed>>, agenda: list<array<string, mixed>>, cadangan: array{hero: bool, unggulan: bool}} */
    public function data(): array
    {
        /** @var array{hero: list<array<string, mixed>>, unggulan: list<array<string, mixed>>, berita: list<array<string, mixed>>, agenda: list<array<string, mixed>>, cadangan: array{hero: bool, unggulan: bool}} */
        return Cache::remember(self::kunci('beranda'), self::TTL, fn (): array => $this->bangun());
    }

    /**
     * Detail satu entri (galeri tayang atau cadangan), null bila tidak ada.
     *
     * @return array<string, mixed>|null
     */
    public function detail(string $slug): ?array
    {
        /** @var array<string, mixed>|null */
        return Cache::remember(self::kunci('detail:'.$slug), self::TTL, function () use ($slug): ?array {
            $g = GaleriPondok::query()->tayang()->with('foto')->where('slug', $slug)->first();

            if ($g !== null) {
                return [
                    ...self::kartu($g),
                    'deskripsi' => $g->deskripsi,
                    'keunggulan' => array_slice($g->keunggulan ?? [], 0, 6),
                    'spmb_jalur_id' => $g->spmb_jalur_id,
                    'foto' => $g->foto->map(fn ($f): array => [
                        'mini' => $f->urlFoto('mini'), 'kartu' => $f->urlFoto('kartu'), 'detail' => $f->urlFoto('detail'), 'keterangan' => $f->keterangan, 'warna' => $f->warnaLatar(),
                    ])->values()->all(),
                    'serupa' => $this->serupa($g->slug, $g->kategori),
                ];
            }

            foreach ([...config('nuqth_publik.hero', []), ...config('nuqth_publik.unggulan', [])] as $c) {
                if (($c['slug'] ?? null) === $slug) {
                    return [
                        ...self::kartuCadangan($c),
                        'deskripsi' => config('nuqth_publik.detail_bawaan.deskripsi'),
                        'keunggulan' => config('nuqth_publik.detail_bawaan.keunggulan', []),
                        'spmb_jalur_id' => null,
                        'foto' => array_map(fn (int $i): array => [
                            'mini' => AsetPublik::demo("pendukung-{$i}-mini.webp"), 'kartu' => AsetPublik::demo("pendukung-{$i}-kartu.webp"),
                            'detail' => AsetPublik::demo("pendukung-{$i}-detail.webp"), 'keterangan' => null, 'warna' => '#1F3A33',
                        ], range(1, 4)),
                        'serupa' => $this->serupa($slug, KategoriGaleri::tryFrom((string) $c['kategori'])),
                    ];
                }
            }

            return null;
        });
    }

    /**
     * Semua foto galeri tayang (halaman /galeri).
     *
     * @return list<array<string, mixed>>
     */
    public function semua(?KategoriGaleri $kategori = null): array
    {
        /** @var list<array<string, mixed>> */
        return Cache::remember(self::kunci('galeri:'.($kategori->value ?? 'semua')), self::TTL, function () use ($kategori): array {
            $daftar = GaleriPondok::query()->tayang()->when($kategori, fn ($q) => $q->where('kategori', $kategori->value))
                ->orderByRaw("case slot_publik when 'hero' then 0 when 'unggulan' then 1 else 2 end")->orderBy('urutan')->orderBy('id')
                ->get()->map(fn (GaleriPondok $g): array => self::kartu($g))->values()->all();

            return $daftar !== [] || $kategori !== null ? $daftar : $this->unggulanCadangan();
        });
    }

    public static function lupakan(): void
    {
        Cache::forever('publik:versi', self::versi() + 1);
    }

    /**
     * Foto kartu hero beranda (D-251): Galeri Pondok slot hero, lalu pengaturan `pondok.foto_hero`, lalu kosong (emblem).
     * Pengaturan dibaca di luar cache karena mengubahnya tidak menaikkan `publik:versi`.
     *
     * @return list<array{src: string, alt: string, judul: string|null, warna: string}>
     */
    public function hero(): array
    {
        $data = $this->data();

        if (! $data['cadangan']['hero']) {
            return array_map(fn (array $k): array => ['src' => (string) $k['detail'], 'alt' => (string) $k['alt'], 'judul' => (string) $k['judul'], 'warna' => (string) $k['warna']], $data['hero']);
        }

        $foto = (string) pengaturan('pondok.foto_hero');

        // Berkas yang sudah hilang dari disk tidak boleh menjadi gambar rusak.
        return $foto !== '' && Storage::disk('public')->exists($foto)
            ? [['src' => AsetPublik::url($foto), 'alt' => 'Foto '.pengaturan('pondok.nama'), 'judul' => null, 'warna' => '#1F3A33']]
            : [];
    }

    /**
     * Unit pendidikan aktif (id => nama), tanpa dibatasi cakupan unit pengguna yang sedang masuk.
     *
     * @return array<int, string>
     */
    public static function unit(): array
    {
        /** @var array<int, string> */
        return Unit::query()->withoutGlobalScopes()->whereNull('deleted_at')->orderBy('id')->pluck('nama', 'id')->all();
    }

    /** Modul aktif global atau di salah satu unit. */
    public static function modulAktif(string $modul): bool
    {
        return self::unitModul($modul) !== [] || app(FeatureFlags::class)->enabled($modul);
    }

    /**
     * Gelombang SPMB yang benar-benar terbuka, atau null bila modul SPMB mati di semua tingkat (D-250).
     * Modul dinilai dengan unit milik gelombang: baris unit mengalahkan baris global, jadi global mati dengan
     * satu unit nyala tetap menampilkan gelombang unit itu. Tanpa cache karena bergantung tanggal hari ini.
     *
     * @return list<array{id: int, nama: string, unit: string, tutup: string}>|null
     */
    public static function spmb(): ?array
    {
        if (! self::modulAktif('spmb')) {
            return null;
        }

        $unit = self::unitModul('spmb');

        return SpmbGelombang::query()->terbuka()->whereIn('unit_id', array_keys($unit))->orderBy('tutup')->orderBy('id')
            ->get(['id', 'nama', 'unit_id', 'tutup'])
            ->map(fn (SpmbGelombang $g): array => ['id' => $g->id, 'nama' => $g->nama, 'unit' => $unit[$g->unit_id], 'tutup' => $g->tutup->toDateString()])
            ->values()->all();
    }

    public static function versi(): int
    {
        return (int) Cache::get('publik:versi', 1);
    }

    /** @return array<int, string> */
    private static function unitModul(string $modul): array
    {
        return array_filter(self::unit(), fn (int $id): bool => app(FeatureFlags::class)->enabled($modul, $id), ARRAY_FILTER_USE_KEY);
    }

    private static function kunci(string $nama): string
    {
        return 'publik:'.self::versi().':'.$nama;
    }

    /** @return array{hero: list<array<string, mixed>>, unggulan: list<array<string, mixed>>, berita: list<array<string, mixed>>, agenda: list<array<string, mixed>>, cadangan: array{hero: bool, unggulan: bool}} */
    private function bangun(): array
    {
        $hero = $this->slot(SlotPublik::Hero);
        $unggulan = $this->slot(SlotPublik::Unggulan);

        return [
            'hero' => $hero !== [] ? $hero : array_map(fn (array $c): array => self::kartuCadangan($c), config('nuqth_publik.hero', [])),
            'unggulan' => $unggulan !== [] ? $unggulan : $this->unggulanCadangan(),
            'berita' => Berita::query()->terbit()->latest('terbit_pada')->limit(3)->get()->map(fn (Berita $b): array => [
                'judul' => $b->judul, 'slug' => $b->slug, 'ringkasan' => $b->ringkasan, 'tanggal' => $b->terbit_pada?->translatedFormat('j F Y'),
                'kartu' => $b->urlFoto('kartu'), 'warna' => $b->warnaLatar(),
            ])->values()->all(),
            'agenda' => DB::table('kalender_events')->whereNull('deleted_at')->where('tanggal_selesai', '>=', today()->toDateString())->whereIn('jenis', ['kegiatan', 'ujian', 'libur'])
                ->orderBy('tanggal_mulai')->limit(4)->get(['judul', 'jenis', 'tanggal_mulai', 'tanggal_selesai'])
                ->map(fn (object $a): array => ['judul' => (string) $a->judul, 'jenis' => (string) $a->jenis, 'mulai' => (string) $a->tanggal_mulai, 'selesai' => (string) $a->tanggal_selesai])
                ->values()->all(),
            'cadangan' => ['hero' => $hero === [], 'unggulan' => $unggulan === []],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function slot(SlotPublik $slot): array
    {
        return GaleriPondok::query()->tayang()->where('slot_publik', $slot->value)->orderBy('urutan')->orderBy('id')->limit((int) $slot->batas())
            ->get()->map(fn (GaleriPondok $g): array => self::kartu($g))->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function unggulanCadangan(): array
    {
        return array_map(fn (array $c): array => self::kartuCadangan($c), config('nuqth_publik.unggulan', []));
    }

    /** @return list<array<string, mixed>> */
    private function serupa(string $kecuali, ?KategoriGaleri $kategori): array
    {
        $daftar = GaleriPondok::query()->tayang()->where('slug', '!=', $kecuali)->whereIn('slot_publik', [SlotPublik::Unggulan->value, SlotPublik::Umum->value])
            ->orderByRaw('case when kategori = ? then 0 else 1 end', [$kategori->value ?? ''])->orderBy('urutan')->limit(4)
            ->get()->map(fn (GaleriPondok $g): array => self::kartu($g))->values()->all();

        if ($daftar !== []) {
            return $daftar;
        }

        return array_slice(array_filter($this->unggulanCadangan(), fn (array $k): bool => $k['slug'] !== $kecuali), 0, 4);
    }

    /** @return array<string, mixed> */
    private static function kartu(GaleriPondok $g): array
    {
        return [
            'slug' => $g->slug,
            'judul' => $g->judul,
            'judul_singkat' => $g->judul_singkat,
            'subjudul' => $g->subjudul_singkat,
            'kategori' => $g->kategori->value,
            'kategori_label' => $g->kategori->getLabel(),
            'besar' => $g->urlFoto('besar'),
            'detail' => $g->urlFoto('detail'),
            'kartu' => $g->urlFoto('kartu'),
            'kartu2x' => $g->urlFoto('kartu2x'),
            'mini' => $g->urlFoto('mini'),
            'warna' => $g->warnaLatar(),
            'alt' => $g->alt_teks ?: $g->judul,
            'cadangan' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    private static function kartuCadangan(array $c): array
    {
        $kategori = KategoriGaleri::tryFrom((string) ($c['kategori'] ?? '')) ?? KategoriGaleri::Kegiatan;
        $b = (string) $c['berkas'];

        return [
            'slug' => (string) $c['slug'],
            'judul' => (string) $c['judul'],
            'judul_singkat' => (string) $c['judul_singkat'],
            'subjudul' => $c['subjudul_singkat'] ?? null,
            'kategori' => $kategori->value,
            'kategori_label' => $kategori->getLabel(),
            'besar' => AsetPublik::demo("{$b}-besar.webp"),
            'detail' => AsetPublik::demo("{$b}-detail.webp"),
            'kartu' => AsetPublik::demo("{$b}-kartu.webp"),
            'kartu2x' => AsetPublik::demo("{$b}-kartu2x.webp"),
            'mini' => AsetPublik::demo("{$b}-mini.webp"),
            'warna' => '#1F3A33',
            'alt' => (string) $c['judul'],
            'cadangan' => true,
        ];
    }
}
