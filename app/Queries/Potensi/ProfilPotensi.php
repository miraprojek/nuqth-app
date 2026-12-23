<?php

namespace App\Queries\Potensi;

use App\Enums\RespondenPotensi;
use App\Models\PotensiDimensi;
use App\Models\PotensiHasil;
use App\Support\Potensi\PersetujuanPotensi;
use App\Support\Potensi\StatistikPotensi;
use Illuminate\Support\Collection;

/** Perbandingan satu santri: persentil kelas, riwayat lintas periode, dan triangulasi diri–wali–guru (§A7). */
final class ProfilPotensi
{
    /**
     * @return list<array{kode: string, nama: string, skor: int|float, maks: int|float, persen: float, band: string, dominan: bool, rata: float|null, selisih: float|null, persentil: float|null}>
     */
    public static function perbandingan(PotensiHasil $hasil): array
    {
        // EQ, SQ, dan penalaran tidak dibandingkan dengan teman sekelas: §B2 melarang peringkat.
        $kelas = $hasil->kelas_id === null || PersetujuanPotensi::perlu($hasil->jenis_analisis) ? collect() : PotensiHasil::query()->withoutGlobalScope('unit')->diri($hasil->jenis_analisis)
            ->where('sesi_id', $hasil->sesi_id)->where('kelas_id', $hasil->kelas_id)->get();

        return array_values($hasil->instrumen->dimensiPakai()->map(function (PotensiDimensi $d) use ($hasil, $kelas): array {
            $x = array_values($kelas->map(fn (PotensiHasil $h): float => (float) ($h->persen[$d->kode] ?? 0))->all());
            $persen = (float) ($hasil->persen[$d->kode] ?? 0);
            $rata = $x === [] ? null : round(StatistikPotensi::rata($x), 1);

            return ['kode' => $d->kode, 'nama' => $d->nama, 'skor' => $hasil->skor[$d->kode] ?? 0, 'maks' => $hasil->maks[$d->kode] ?? 0, 'persen' => $persen,
                'band' => (string) ($hasil->kategori[$d->kode] ?? ''), 'dominan' => in_array($d->kode, $hasil->dominan, true),
                'rata' => $rata, 'selisih' => $rata === null ? null : round($persen - $rata, 1), 'persentil' => StatistikPotensi::persentil($x, $persen)];
        })->all());
    }

    /** @return Collection<int, PotensiHasil> terlama lebih dulu */
    public static function riwayat(PotensiHasil $hasil): Collection
    {
        return PotensiHasil::query()->withoutGlobalScope('unit')->with(['sesi.tahunAjaran', 'kelas'])->diri($hasil->jenis_analisis)
            ->where('santri_id', $hasil->santri_id)->orderBy('dihitung_at')->orderBy('id')->get()->toBase();
    }

    /**
     * Sumber pengamat diambil yang terbaru per jenis pengisi pada tahun ajaran bernama sama; beberapa guru dirata-ratakan.
     *
     * @return array{sumber: array<string, array{n: int, persen: array<string, float>, dominan: list<string>}>, sepakat: list<string>}
     */
    public static function triangulasi(PotensiHasil $hasil): array
    {
        $tahun = $hasil->sesi->tahunAjaran->nama;
        $pengamat = PotensiHasil::query()->withoutGlobalScope('unit')->with(['lembar', 'sesi.tahunAjaran'])->where('jenis_analisis', $hasil->jenis_analisis)
            ->where('santri_id', $hasil->santri_id)->where('responden', '!=', RespondenPotensi::Santri->value)->orderBy('dihitung_at')->orderBy('id')->get()
            ->filter(fn (PotensiHasil $h): bool => $h->sesi->tahunAjaran->nama === $tahun)
            ->keyBy(fn (PotensiHasil $h): string => $h->responden->value.'-'.$h->lembar->penilai_user_id);
        // Dibuka dari hasil pengamat: kolom diri tetap diisi angket santri sendiri, bukan angka pengamat itu.
        $diri = $hasil->responden === RespondenPotensi::Santri ? $hasil
            : self::riwayat($hasil)->last(fn (PotensiHasil $h): bool => $h->sesi->tahunAjaran->nama === $tahun);
        $sumber = $diri === null ? [] : [RespondenPotensi::Santri->value => ['n' => 1, 'persen' => array_map(floatval(...), $diri->persen), 'dominan' => $diri->dominan]];

        foreach ([RespondenPotensi::WaliSantri, RespondenPotensi::Guru, RespondenPotensi::WaliAsuh] as $r) {
            $milik = $pengamat->filter(fn (PotensiHasil $h): bool => $h->responden === $r)->values();

            if ($milik->isEmpty()) {
                continue;
            }

            $sumber[$r->value] = [
                'n' => $milik->count(),
                'persen' => array_combine($hasil->urutan, array_map(fn (string $k): float => round(StatistikPotensi::rata(array_values($milik->map(fn (PotensiHasil $h): float => (float) ($h->persen[$k] ?? 0))->all())), 1), $hasil->urutan)),
                // Beberapa guru: dimensi dianggap dominan bila minimal separuhnya sepakat.
                'dominan' => array_values(array_filter($hasil->urutan, fn (string $k): bool => $milik->filter(fn (PotensiHasil $h): bool => in_array($k, $h->dominan, true))->count() * 2 >= $milik->count())),
            ];
        }

        return ['sumber' => $sumber, 'sepakat' => array_values(array_filter($hasil->urutan, fn (string $k): bool => count(array_filter($sumber, fn (array $s): bool => in_array($k, $s['dominan'], true))) >= 2))];
    }
}
