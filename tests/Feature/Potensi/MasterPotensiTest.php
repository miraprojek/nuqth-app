<?php

use App\Models\PotensiButir;
use App\Models\PotensiDimensi;
use App\Models\PotensiInstrumen;
use App\Models\PotensiKategori;
use App\Models\PotensiTeks;
use Database\Seeders\PotensiMasterSeeder;

it('menyemai master potensi secara idempoten tanpa menimpa suntingan', function () {
    $this->seed(PotensiMasterSeeder::class);
    PotensiButir::query()->where('kode_butir', 'KM-001')->firstOrFail()->update(['teks' => 'Teks disunting pondok']);
    $this->seed(PotensiMasterSeeder::class);

    expect(PotensiInstrumen::query()->count())->toBe(8)->and(PotensiDimensi::query()->count())->toBe(26)
        ->and(PotensiButir::query()->count())->toBe(253)->and(PotensiButir::query()->where('aktif', false)->pluck('kode_dimensi')->countBy()->all())->toBe(['S' => 10])
        ->and(PotensiKategori::query()->count())->toBe(28)
        // Instrumen lanjutan (12E-2): uji coba, tidak aktif, dan disclaimer wajib.
        ->and(PotensiInstrumen::query()->where('status_validasi', 'UJI_COBA')->where('aktif', false)->whereIn('jenis_analisis', ['EQ', 'SQ', 'PENALARAN'])->orderBy('urut')->pluck('kode')->all())->toBe(['EQ', 'EQ_WALI', 'SQ', 'PENALARAN'])
        ->and(PotensiInstrumen::query()->where('kode', 'SQ')->value('disclaimer'))->toContain('bukan penilaian atas keimanan')->toContain('hukuman, peringkat')
        ->and(PotensiTeks::query()->where('kategori', 'aturan_silang')->count())->toBeGreaterThanOrEqual(5)
        ->and(PotensiTeks::query()->where('jenis_analisis', 'KM')->pluck('kategori')->countBy()->only(['template_narasi', 'arketipe', 'flag'])->all())->toBe(['template_narasi' => 12, 'arketipe' => 28, 'flag' => 5])
        ->and(PotensiTeks::query()->where('jenis_analisis', 'KM')->whereNotIn('kategori', ['template_narasi', 'arketipe', 'flag'])->count())->toBe(25)
        ->and(PotensiButir::query()->where('kode_butir', 'KM-001')->value('teks'))->toBe('Teks disunting pondok')
        ->and(count(PotensiDimensi::query()->firstOrFail()->deskripsi))->toBe(13);
});

it('mengunci kode dimensi KM-001 sampai KM-080 dan menyembunyikan kunci', function () {
    $this->seed(PotensiMasterSeeder::class);
    $b = PotensiButir::query()->where('kode_butir', 'KM-080')->firstOrFail();

    expect(array_keys($b->toArray()))->not->toContain('kode_dimensi')->not->toContain('kunci')
        ->and(fn () => $b->update(['kode_dimensi' => 'B']))->toThrow(LogicException::class);

    PotensiButir::query()->where('kode_butir', 'KM-081')->firstOrFail()->update(['kode_dimensi' => 'I']);
});
