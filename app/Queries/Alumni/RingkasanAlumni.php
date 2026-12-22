<?php

namespace App\Queries\Alumni;

use App\Models\Alumni;
use App\Support\Ekspor\SelAman;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Angka Dasbor Alumni dan isi ekspornya (Tahap 12D-2). `angkatan` = tahun lulus, `angkatan_ke` = nomor angkatan pondok. */
final class RingkasanAlumni
{
    /**
     * @param  Builder<Alumni>  $q
     * @param  'angkatan'|'angkatan_ke'  $kolom
     * @return array{total: int, akun: int, tracer: int, historis: int, per_angkatan: array<string, int>, kegiatan: array<string, int>, kota: array<string, int>}
     */
    public function hitung(Builder $q, string $kolom): array
    {
        $kelompok = fn (string $k, int $batas): array => (clone $q)->whereNotNull($k)->toBase()->selectRaw("{$k} as k, count(*) as n")->groupBy($k)
            ->when($k === $kolom, fn ($w) => $w->orderByDesc($k), fn ($w) => $w->orderByDesc('n'))->limit($batas)->pluck('n', 'k')->map(fn ($n): int => (int) $n)->all();

        return [
            'total' => (clone $q)->count(),
            'akun' => (clone $q)->whereHas('user', fn ($u) => $u->where('status', 'aktif'))->count(),
            'tracer' => (clone $q)->where(fn ($w) => $w->has('riwayat')->orHas('respon'))->count(),
            'historis' => (clone $q)->whereNull('santri_id')->count(),
            'per_angkatan' => $kelompok($kolom, 15), 'kegiatan' => $kelompok('kegiatan', 10), 'kota' => $kelompok('kota', 8),
        ];
    }

    /** @param Builder<Alumni> $q */
    public function tulisExcel(Builder $q, string $path): int
    {
        $w = new Writer;
        $w->openToFile($path);
        $w->addRow(Row::fromValues(['NIS Lama', 'Nama', 'L/P', 'Unit', 'Tahun Masuk', 'Tahun Lulus', 'Angkatan Ke', 'Nama Angkatan', 'HP', 'Email', 'Kota', 'Kegiatan', 'Instansi', 'Akun Portal']));
        $n = 0;

        foreach ((clone $q)->with(['unit', 'user'])->reorder('id')->lazy(500) as $a) {
            $w->addRow(Row::fromValues(SelAman::baris([
                $a->no_induk, $a->nama, $a->jenis_kelamin?->value, $a->unit?->kode, $a->tahun_masuk, $a->angkatan, $a->angkatan_ke, $a->nama_angkatan, $a->phone, $a->email, $a->kota,
                $a->kegiatan?->getLabel(), $a->instansi, $a->user === null ? 'Belum' : 'Ada',
            ])));
            $n++;
        }

        $w->close();

        return $n;
    }
}
