<?php

namespace App\Queries\Potensi;

use App\Enums\MetodeSkorPotensi;
use App\Enums\RespondenPotensi;
use App\Enums\StatusLembarPotensi;
use App\Models\Kelas;
use App\Models\PotensiButir;
use App\Models\PotensiDimensi;
use App\Models\PotensiHasil;
use App\Models\PotensiInstrumen;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Support\Potensi\PersetujuanPotensi;
use App\Support\Potensi\StatistikPotensi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Rekap satu sesi: agregat per dimensi, heatmap, monitor peserta, dan kualitas instrumen (SPEK-ANALISIS-POTENSI §A7). */
final class RekapPotensi
{
    public const BAND = ['Rendah', 'Sedang', 'Tinggi', 'Sangat Tinggi'];

    private const TERATAS = 3;

    /**
     * Agregat per dimensi dari sekumpulan hasil berinstrumen sama.
     *
     * @param  Collection<int, PotensiHasil>  $hasil
     * @return list<array{kode: string, nama: string, rata: float|null, sb: float|null, dominan: int, band: array<string, int>, strategi: string}>
     */
    public static function agregat(Collection $hasil, PotensiInstrumen $instrumen): array
    {
        $label = $instrumen->metode_skor === MetodeSkorPotensi::HitungYa ? self::BAND : $instrumen->kategori()->pluck('label')->unique()->all();

        return array_values($instrumen->dimensiPakai()->map(function (PotensiDimensi $d) use ($hasil, $label): array {
            $x = array_values($hasil->map(fn (PotensiHasil $h): float => (float) ($h->persen[$d->kode] ?? 0))->all());
            $band = array_fill_keys($label, 0);

            foreach ($hasil as $h) {
                $b = $h->kategori[$d->kode] ?? null;

                if ($b !== null) {
                    $band[$b] = ($band[$b] ?? 0) + 1;
                }
            }

            return [
                'kode' => $d->kode, 'nama' => $d->nama,
                'rata' => $x === [] ? null : round(StatistikPotensi::rata($x), 1),
                'sb' => $x === [] ? null : round(sqrt(StatistikPotensi::ragam($x)), 1),
                'dominan' => $hasil->filter(fn (PotensiHasil $h): bool => in_array($d->kode, $h->dominan, true))->count(),
                'band' => $band, 'strategi' => (string) ($d->deskripsi['strategi_guru'] ?? $d->deskripsi['strategi_ustadz'] ?? ''),
            ];
        })->all());
    }

    /**
     * @param  list<int>  $kelasIds  rombel yang boleh dilihat (dari AksesPotensi::kelasSesi)
     * @return array{peserta: int, selesai: int, flag: int, dimensi: list<array<string, mixed>>, teratas: list<array<string, mixed>>, siswa: Collection<int, PotensiHasil>}
     */
    public static function sesi(PotensiSesi $sesi, array $kelasIds): array
    {
        $peserta = $sesi->peserta($kelasIds)->pluck('id');
        $siswa = self::hasilSesi($sesi, $kelasIds);
        $dimensi = self::agregat($siswa, $sesi->instrumen);

        return [
            'peserta' => $peserta->merge($siswa->pluck('santri_id'))->unique()->count(), 'selesai' => $siswa->count(),
            'flag' => $siswa->filter(fn (PotensiHasil $h): bool => $h->flag_kualitas !== [])->count(),
            'dimensi' => $dimensi,
            'teratas' => $siswa->isEmpty() ? [] : array_slice(collect($dimensi)->sortByDesc('rata')->values()->all(), 0, self::TERATAS),
            'siswa' => $siswa,
        ];
    }

    /**
     * @param  list<int>  $kelasIds
     * @return Collection<int, PotensiHasil>
     */
    public static function hasilSesi(PotensiSesi $sesi, array $kelasIds): Collection
    {
        return PersetujuanPotensi::saring(PotensiHasil::query()->withoutGlobalScope('unit'))->with(['santri', 'kelas'])->where('sesi_id', $sesi->id)->rombel($kelasIds)->get()->toBase()
            ->sortBy(fn (PotensiHasil $h): string => $h->santri->nama)->values();
    }

    /**
     * Status tiap peserta. Angket guru boleh punya beberapa pengisi; yang ditampilkan lembar paling maju.
     *
     * @param  list<int>  $kelasIds
     * @return list<array{santri: Santri, status: 'BELUM'|'PROSES'|'SELESAI', progres: int, flag: list<string>, lembar_id: int|null, durasi: int|null, pada: Carbon|null}>
     */
    public static function monitor(PotensiSesi $sesi, array $kelasIds): array
    {
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->with('hasil')->where('sesi_id', $sesi->id)->whereNotNull('slot')->orderBy('progres')->orderBy('status')->get()->keyBy('santri_id');

        return array_values($sesi->peserta($kelasIds)->map(function (Santri $s) use ($lembar): array {
            $l = $lembar->get($s->id);

            return [
                'santri' => $s, 'status' => $l === null ? 'BELUM' : ($l->status === StatusLembarPotensi::Selesai ? 'SELESAI' : 'PROSES'),
                'progres' => $l->progres ?? 0, 'flag' => $l?->hasil->flag_kualitas ?? [], 'lembar_id' => $l?->id, 'durasi' => $l?->durasi_detik, 'pada' => $l->selesai_at ?? $l?->mulai_at,
            ];
        })->all());
    }

    /**
     * Reliabilitas (KR-20 atau Alpha Cronbach, rumusnya sama) dan analisis butir per dimensi, hanya dari lembar yang lengkap.
     * Butir Likert negatif dibalik dulu dan pilihan ganda dinilai benar/salah.
     *
     * @param  list<int>  $kelasIds
     * @return array{n: int, dimensi: list<array{kode: string, nama: string, n: int, kr20: float|null, tafsir: string, butir: list<array{kode: string, teks: string, p: float, r: float|null, catatan: string}>}>}
     */
    public static function kualitas(PotensiSesi $sesi, array $kelasIds): array
    {
        return self::kualitasLembar($sesi->instrumen, self::hasilSesi($sesi, $kelasIds)->pluck('lembar_id'));
    }

    /**
     * Kualitas satu instrumen dari semua sesi yang memakainya (dasar validasi UJI_COBA → BAKU).
     *
     * @return array{n: int, dimensi: list<array{kode: string, nama: string, n: int, kr20: float|null, tafsir: string, butir: list<array{kode: string, teks: string, p: float, r: float|null, catatan: string}>}>}
     */
    public static function kualitasInstrumen(PotensiInstrumen $instrumen): array
    {
        return self::kualitasLembar($instrumen, PersetujuanPotensi::saring(PotensiHasil::query()->withoutGlobalScope('unit'))->where('instrumen_id', $instrumen->id)->pluck('lembar_id'));
    }

    /**
     * @param  Collection<array-key, mixed>  $lembarIds
     * @return array{n: int, dimensi: list<array{kode: string, nama: string, n: int, kr20: float|null, tafsir: string, butir: list<array{kode: string, teks: string, p: float, r: float|null, catatan: string}>}>}
     */
    private static function kualitasLembar(PotensiInstrumen $instrumen, Collection $lembarIds): array
    {
        $butir = $instrumen->butirPakai();
        $kode = $butir->pluck('kode_butir')->all();
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->whereIn('id', $lembarIds)->get()
            ->filter(fn (PotensiLembar $l): bool => $l->sumber === 'IMPOR' || array_diff($kode, array_keys($l->jawaban)) === [])->values();

        $maks = $instrumen->skala === 'LIKERT_5' ? 5 : 4;
        $nilai = fn (PotensiButir $b, mixed $v): int => match (true) {
            $instrumen->metode_skor === MetodeSkorPotensi::JumlahBenar => $v === $b->kunci ? 1 : 0,
            $b->arah === 'NEGATIF' => $maks + 1 - (int) $v,
            default => (int) $v,
        };

        return ['n' => $lembar->count(), 'dimensi' => array_values($instrumen->dimensiPakai()->map(function (PotensiDimensi $d) use ($butir, $lembar, $nilai): array {
            $milik = $butir->where('kode_dimensi', $d->kode)->values();
            $s = StatistikPotensi::dimensi(array_values($lembar->map(fn (PotensiLembar $l): array => array_values($milik->map(fn (PotensiButir $b): int => $nilai($b, $l->jawaban[$b->kode_butir] ?? 0))->all()))->all()));

            return ['kode' => $d->kode, 'nama' => $d->nama, 'n' => $s['n'], 'kr20' => $s['kr20'], 'tafsir' => $s['tafsir'],
                'butir' => array_map(fn (array $x, PotensiButir $b): array => ['kode' => $b->kode_butir, 'teks' => $b->teks, ...$x], $s['butir'], $s['butir'] === [] ? [] : $milik->all())];
        })->all())];
    }

    /**
     * @param  list<int>  $kelasIds
     * @return array<int, string> rombel sesi yang boleh dilihat, untuk pilihan saring
     */
    public static function pilihanKelas(PotensiSesi $sesi, array $kelasIds): array
    {
        return $sesi->kelas()->whereIn('id', $kelasIds)->mapWithKeys(fn (Kelas $k): array => [$k->id => $k->nama])->all();
    }

    public static function untukPengamat(PotensiSesi $sesi): bool
    {
        return $sesi->responden !== RespondenPotensi::Santri;
    }
}
