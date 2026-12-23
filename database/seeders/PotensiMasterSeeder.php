<?php

namespace Database\Seeders;

use App\Models\PotensiButir;
use App\Models\PotensiDimensi;
use App\Models\PotensiInstrumen;
use App\Models\PotensiKategori;
use App\Models\PotensiTeks;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

/**
 * Master Analisis Potensi dari `database/data/km_master_data.json` (Tahap 12E-1): 4 instrumen, 12 dimensi, 152 butir,
 * 25 teks, 12 template narasi, 28 arketipe, dan 5 label catatan kualitas.
 *
 * Tahap 12E-2 menambah 4 instrumen dari `potensi_lanjutan_master.json`.
 *
 * Idempoten: hanya menambah yang belum ada, jadi suntingan pondok tidak tertimpa (D-016).
 */
class PotensiMasterSeeder extends Seeder
{
    private const RESPONDEN = ['SISWA' => 'SANTRI', 'ORTU' => 'WALI_SANTRI', 'GURU' => 'GURU'];

    /** Band intensitas §A5.3 (persen ≤ batas). */
    private const BAND = ['Rendah' => 30, 'Sedang' => 60, 'Tinggi' => 80, 'Sangat Tinggi' => 100];

    private const BUKAN_DESKRIPSI = ['dimensi_id', 'instrumen_id', 'kode', 'urut', 'nama', 'nama_en', 'warna', 'ikon', 'aktif'];

    public function run(): void
    {
        /** @var array<string, mixed> $d */
        $d = File::json(database_path('data/km_master_data.json'));
        $disclaimer = (string) array_column($d['teks'], 'isi', 'kategori')['disclaimer'];
        $id = [];

        foreach ($d['instrumen'] as $i) {
            $id[$i['instrumen_id']] = PotensiInstrumen::query()->withoutGlobalScopes()->firstOrCreate(
                ['unit_id' => null, 'kode' => $i['kode'], 'versi' => 1],
                [
                    'jenis_analisis' => $i['dimensi_ref'], 'nama' => $i['nama'], 'deskripsi' => $i['deskripsi'], 'responden' => self::RESPONDEN[$i['responden']],
                    'skala' => $i['skala'], 'metode_skor' => 'HITUNG_YA', 'ambang_dominan' => $i['ambang_dominan'], 'fallback_maks' => true,
                    'acak_soal' => $i['acak_soal'], 'min_detik_wajar' => 120, 'petunjuk' => $i['petunjuk'], 'disclaimer' => $disclaimer,
                    'status_validasi' => $i['status_validasi'], 'aktif' => $i['aktif'], 'urut' => $i['urut'],
                    'dimensi_ref_id' => $i['dimensi_ref'] === $i['instrumen_id'] ? null : $id[$i['dimensi_ref']],
                ],
            )->id;
        }

        $this->tambah(PotensiDimensi::class, $id, 'kode', array_map(fn (array $x): array => [
            'instrumen_id' => $id[$x['instrumen_id']], ...collect($x)->only(['kode', 'urut', 'nama', 'nama_en', 'warna', 'ikon', 'aktif'])->all(),
            'deskripsi' => array_diff_key($x, array_flip(self::BUKAN_DESKRIPSI)),
        ], $d['dimensi']));

        $this->tambah(PotensiButir::class, $id, 'kode_butir', array_map(fn (array $x): array => [
            'instrumen_id' => $id[$x['instrumen_id']], 'kode_butir' => $x['item_id'], 'no_urut' => $x['no_urut'], 'teks' => $x['teks'],
            'kode_dimensi' => $x['kode_dimensi'], 'arah' => 'POSITIF', 'aktif' => $x['aktif'],
        ], $d['item']));

        foreach ($id as $instrumenId) {
            if (! PotensiKategori::query()->withTrashed()->where('instrumen_id', $instrumenId)->exists()) {
                foreach (self::BAND as $label => $batas) {
                    PotensiKategori::query()->create(['instrumen_id' => $instrumenId, 'batas_atas' => $batas, 'label' => $label]);
                }
            }
        }

        foreach ($d['teks'] as $t) {
            $this->teks($t['kategori'], $t['teks_id'], $t['urut'], $t['isi'], $t['judul'], null, $t['aktif']);
        }

        $urut = 0;

        foreach ($d['narasi']['template'] as $kunci => $isi) {
            $this->teks('template_narasi', $kunci, ++$urut, $isi);
        }

        foreach ($d['narasi']['kombinasi'] as $kunci => $a) {
            $this->teks('arketipe', $kunci, ++$urut, $a['deskripsi'], $a['label'], ['bidang' => $a['bidang']]);
        }

        foreach ($d['narasi']['flag_label'] as $kunci => $isi) {
            $this->teks('flag', $kunci, ++$urut, $isi);
        }

        $this->lanjutan();
    }

    /** Instrumen EQ, EQ_WALI, SQ, dan penalaran (12E-2): draf berstatus UJI_COBA dan tidak aktif sampai BK mengaktifkannya. */
    private function lanjutan(): void
    {
        /** @var array<string, mixed> $d */
        $d = File::json(database_path('data/potensi_lanjutan_master.json'));
        $id = [];

        foreach ($d['instrumen'] as $i) {
            $id[$i['kode']] = PotensiInstrumen::query()->withoutGlobalScopes()->firstOrCreate(
                ['unit_id' => null, 'kode' => $i['kode'], 'versi' => 1],
                [...array_diff_key($i, array_flip(['kode', 'kategori', 'dimensi', 'butir', 'dimensi_ref'])), 'dimensi_ref_id' => isset($i['dimensi_ref']) ? $id[$i['dimensi_ref']] : null, 'status_validasi' => 'UJI_COBA', 'aktif' => false],
            )->id;
            $milik = ['instrumen_id' => $id[$i['kode']]];

            $this->tambah(PotensiDimensi::class, [$i['kode'] => $id[$i['kode']]], 'kode', array_map(fn (array $x): array => $milik + $x, $i['dimensi']));
            $this->tambah(PotensiButir::class, [$i['kode'] => $id[$i['kode']]], 'kode_butir', array_map(fn (array $x): array => $milik + $x, $i['butir']));

            if (! PotensiKategori::query()->withTrashed()->where($milik)->exists()) {
                foreach ($i['kategori'] as $label => $batas) {
                    PotensiKategori::query()->create([...$milik, 'batas_atas' => $batas, 'label' => $label]);
                }
            }
        }

        foreach ($d['teks'] as $urut => $t) {
            $this->teks($t['kategori'], $t['kunci'], $urut + 1, $t['isi'], $t['judul'] ?? null, $t['data'] ?? null, jenis: $t['jenis_analisis']);
        }
    }

    /**
     * @param  class-string<PotensiDimensi|PotensiButir>  $model
     * @param  array<string, int>  $instrumen
     * @param  list<array<string, mixed>>  $baris
     */
    private function tambah(string $model, array $instrumen, string $kolom, array $baris): void
    {
        $ada = $model::query()->withTrashed()->whereIn('instrumen_id', $instrumen)->get(['instrumen_id', $kolom])
            ->map(fn (PotensiDimensi|PotensiButir $m): string => $m->instrumen_id.'|'.$m->getAttribute($kolom))->flip();

        foreach ($baris as $b) {
            if (! $ada->has($b['instrumen_id'].'|'.$b[$kolom])) {
                $model::query()->create($b);
            }
        }
    }

    /** @param  array<string, mixed>|null  $data */
    private function teks(string $kategori, string $kunci, int $urut, string $isi, ?string $judul = null, ?array $data = null, bool $aktif = true, string $jenis = 'KM'): void
    {
        PotensiTeks::query()->withoutGlobalScopes()->firstOrCreate(
            ['unit_id' => null, 'jenis_analisis' => $jenis, 'kategori' => $kategori, 'kunci' => $kunci],
            ['urut' => $urut, 'isi' => $isi, 'judul' => $judul, 'data' => $data, 'aktif' => $aktif],
        );
    }
}
