<?php

namespace App\Queries\Analitik;

use App\Enums\Semester;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\PengaturanRapor;
use App\Support\Analitik\HitungEws;
use Illuminate\Support\Collection;

/**
 * Laporan Analitik Hasil Belajar lembaga (Tahap 12D-1), jalur Formal & Pondok: 4 KPI, tren per semester (kohort),
 * sebaran rata-rata santri + KKM, radar rumpun, tabel per mapel, daftar EWS, dan 5 besar. `sementara` = masih ada
 * nilai yang belum final.
 */
final class AnalitikHasilBelajar
{
    public const RUMPUN = ['umum' => 'Umum', 'kejuruan' => 'Kejuruan', 'diniyah' => 'Keagamaan', 'muatan_lokal' => 'Muatan Lokal'];

    public function __construct(private readonly RekapSemester $rekap) {}

    /**
     * Rombel sesuai filter (unit × tahun ajaran × jalur, opsional satu rombel).
     *
     * @return Collection<int, Kelas>
     */
    public static function rombel(TipeRombel $jalur, int $unitId, int $tahunAjaranId, ?int $kelasId = null): Collection
    {
        return Kelas::query()->withoutGlobalScopes()->whereNull('deleted_at')->with(['unit' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('unit_id', $unitId)->where('tahun_ajaran_id', $tahunAjaranId)->where('tipe_rombel', $jalur->value)
            ->when($kelasId, fn ($q) => $q->whereKey($kelasId))->orderBy('tingkat')->orderBy('nama')->get();
    }

    /** @return array<string, mixed> */
    public function hitung(TipeRombel $jalur, int $unitId, int $tahunAjaranId, Semester $semester, ?int $kelasId = null): array
    {
        $rombel = self::rombel($jalur, $unitId, $tahunAjaranId, $kelasId);
        $aturan = PengaturanRapor::untukUnit($unitId)->ewsAturan();
        $santri = [];
        $sementara = false;

        foreach ($rombel as $k) {
            foreach ($this->rekap->untuk($k, $semester) as $id => $b) {
                $santri[$id] = [...$b, 'santri_id' => $id, 'kelas' => $k->nama, 'indeks' => RekapSemester::indeks($k, $semester)];
                $sementara = $sementara || ! $b['final'];
            }
        }

        $riwayat = $this->rekap->riwayat(array_keys($santri), $jalur);
        $mapel = [];
        $rumpun = [];
        $sel = $tuntas = 0;

        foreach ($santri as $id => &$s) {
            $bawah = 0;

            foreach ($s['mapel'] as $m) {
                if ($m['nilai'] === null) {
                    continue;
                }

                $mapel[$m['nama']]['kkm'] = (float) $m['kkm'];
                $mapel[$m['nama']]['nilai'][] = (float) $m['nilai'];
                $rumpun[self::rumpun($jalur, $m)][] = (float) $m['nilai'];
                $sel++;
                $lulus = $m['nilai'] >= $m['kkm'];
                $tuntas += (int) $lulus;
                $bawah += (int) ! $lulus;
            }

            $sebelum = $s['indeks'] !== null && isset($riwayat[$id][$s['indeks'] - 1])
                ? ($this->rekap->untuk($riwayat[$id][$s['indeks'] - 1]['kelas'], $riwayat[$id][$s['indeks'] - 1]['semester'])[$id]['rata'] ?? null)
                : null;
            $s['ews'] = HitungEws::nilai($s['rata'], $sebelum, $bawah, (int) $s['kehadiran']['alpa'], $aturan);
            $s['bawah'] = $bawah;
        }
        unset($s);

        $rata = array_values(array_filter(array_column($santri, 'rata'), fn (?float $v): bool => $v !== null));
        $ews = array_count_values(array_map(fn (array $s): string => $s['ews']['status'], $santri)) + ['merah' => 0, 'kuning' => 0, 'hijau' => 0];
        $kkm = $mapel === [] ? null : self::modus(array_column($mapel, 'kkm'));
        $urut = $santri;
        usort($urut, fn (array $a, array $b): int => ($b['rata'] ?? -1) <=> ($a['rata'] ?? -1));

        return [
            'sementara' => $sementara,
            'rombel' => $rombel->pluck('nama')->all(),
            'kpi' => [
                'santri' => count($santri),
                'rata' => self::rata($rata),
                'tuntas_persen' => $sel === 0 ? null : round($tuntas * 100 / $sel, 1),
                'ews' => ['merah' => $ews['merah'], 'kuning' => $ews['kuning'], 'hijau' => $ews['hijau']],
            ],
            'kkm' => $kkm,
            'tren' => $this->tren($santri, $riwayat),
            'distribusi' => $rata,
            'rumpun' => ['sumbu' => array_keys($rumpun), 'nilai' => array_map(fn (array $v): ?float => self::rata($v), array_values($rumpun))],
            'mapel' => array_map(fn (string $nama, array $m): array => [
                'nama' => $nama, 'kkm' => $m['kkm'], 'rata' => self::rata($m['nilai']), 'min' => min($m['nilai']), 'maks' => max($m['nilai']),
                'tuntas_persen' => round(count(array_filter($m['nilai'], fn (float $v): bool => $v >= $m['kkm'])) * 100 / count($m['nilai']), 1),
                'bawah' => count(array_filter($m['nilai'], fn (float $v): bool => $v < $m['kkm'])),
            ], array_keys($mapel), array_values($mapel)),
            'ews' => array_values(array_map(fn (array $s): array => [
                'santri_id' => $s['santri_id'], 'nama' => $s['nama'], 'kelas' => $s['kelas'], 'rata' => $s['rata'], 'status' => $s['ews']['status'], 'alasan' => $s['ews']['alasan'],
            ], array_filter($urut, fn (array $s): bool => $s['ews']['status'] !== 'hijau'))),
            'top' => array_map(fn (array $s): array => ['nama' => $s['nama'], 'kelas' => $s['kelas'], 'rata' => $s['rata']], array_slice(array_values(array_filter($urut, fn (array $s): bool => $s['rata'] !== null)), 0, 5)),
        ];
    }

    /** @param array<string, mixed> $m */
    public static function rumpun(TipeRombel $jalur, array $m): string
    {
        return $jalur === TipeRombel::PondokTmi && filled($m['bidang']['nama'] ?? null)
            ? (string) $m['bidang']['nama']
            : (self::RUMPUN[$m['kelompok'] ?? 'umum'] ?? 'Umum');
    }

    /** @param list<float> $v */
    public static function rata(array $v): ?float
    {
        return $v === [] ? null : round(array_sum($v) / count($v), 2);
    }

    /**
     * Rata-rata lembaga per indeks semester dari riwayat kohort yang sedang difilter.
     *
     * @param  array<int, array<string, mixed>>  $santri
     * @param  array<int, array<int, array{kelas: Kelas, semester: Semester}>>  $riwayat
     * @return array{label: list<string>, nilai: list<float|null>}
     */
    private function tren(array $santri, array $riwayat): array
    {
        $per = [];

        foreach ($santri as $id => $s) {
            foreach ($riwayat[$id] ?? [] as $i => $r) {
                if ($s['indeks'] !== null && $i < $s['indeks'] && ($v = $this->rekap->untuk($r['kelas'], $r['semester'])[$id]['rata'] ?? null) !== null) {
                    $per[$i][] = (float) $v;
                }
            }

            if ($s['indeks'] !== null && $s['rata'] !== null) {
                $per[$s['indeks']][] = (float) $s['rata'];
            }
        }

        ksort($per);

        return ['label' => array_map(fn (int $i): string => "Sem {$i}", array_keys($per)), 'nilai' => array_map(fn (array $v): ?float => self::rata($v), array_values($per))];
    }

    /** @param list<float> $v */
    private static function modus(array $v): float
    {
        $hit = array_count_values(array_map(fn (float $x): string => (string) $x, $v));
        arsort($hit);

        return (float) array_key_first($hit);
    }
}
