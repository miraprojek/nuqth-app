<?php

namespace App\Queries\Analitik;

use App\Enums\Semester;
use App\Models\Kelas;
use App\Models\PengaturanRapor;
use App\Models\Santri;
use App\Support\Analitik\HitungEws;
use App\Support\Analitik\IndeksSemester;

/**
 * Profil Perkembangan per santri (Tahap 12D-1): Formal Sem 1–6, Pondok Biasa Sem 1–12 / Intensif Sem 1–6.
 * Tren santri vs rata-rata rombel, radar rumpun semester terakhir, tabel nilai lintas semester, riwayat + EWS.
 */
final class ProfilPerkembangan
{
    public function __construct(private readonly RekapSemester $rekap) {}

    /**
     * @param  list<int>|null  $santriIds  null = semua anggota rombel
     * @return list<array<string, mixed>>
     */
    public function kelas(Kelas $kelas, Semester $semester, ?array $santriIds = null): array
    {
        $ids = array_keys($this->rekap->untuk($kelas, $semester));
        $ids = $santriIds === null ? $ids : array_values(array_intersect($ids, $santriIds));
        $riwayat = $this->rekap->riwayat($ids, $kelas->tipe_rombel);
        $aturan = PengaturanRapor::untukUnit($kelas->unit_id)->ewsAturan();
        $sekarang = RekapSemester::indeks($kelas, $semester);
        $santri = Santri::query()->withoutGlobalScopes()->withTrashed()->whereIn('id', $ids === [] ? [0] : $ids)->get()->keyBy('id');

        return array_map(fn (int $id): array => $this->satu($id, $santri->get($id), $kelas, $semester, $sekarang, $riwayat[$id] ?? [], $aturan), $ids);
    }

    /**
     * @param  array<int, array{kelas: Kelas, semester: Semester}>  $riwayat
     * @param  array{turun: int, mapel_bawah: int, alpa: int}  $aturan
     * @return array<string, mixed>
     */
    private function satu(int $id, ?Santri $s, Kelas $kelas, Semester $semester, ?int $sekarang, array $riwayat, array $aturan): array
    {
        if ($sekarang !== null) {
            $riwayat[$sekarang] = ['kelas' => $kelas, 'semester' => $semester];
            $riwayat = array_filter($riwayat, fn (int $i): bool => $i <= $sekarang, ARRAY_FILTER_USE_KEY);
        }

        ksort($riwayat);
        $baris = [];
        $nilaiMapel = [];
        $sebelum = null;

        foreach ($riwayat as $i => $r) {
            $rombel = $this->rekap->untuk($r['kelas'], $r['semester']);
            $b = $rombel[$id] ?? null;

            if ($b === null) {
                continue;
            }

            $bawah = count(array_filter($b['mapel'], fn (array $m): bool => $m['nilai'] !== null && $m['nilai'] < $m['kkm']));
            $baris[] = [
                'indeks' => $i,
                'label' => "Sem {$i}",
                'kelas' => $r['kelas']->nama,
                'tahun_ajaran' => $r['kelas']->tahunAjaran->nama ?? null,
                'semester' => $r['semester']->value,
                'rata' => $b['rata'],
                'rata_kelas' => AnalitikHasilBelajar::rata(array_values(array_filter(array_column($rombel, 'rata'), fn (?float $v): bool => $v !== null))),
                'bawah' => $bawah,
                'alpa' => (int) $b['kehadiran']['alpa'],
                'final' => $b['final'],
                'ews' => HitungEws::nilai($b['rata'], $sebelum, $bawah, (int) $b['kehadiran']['alpa'], $aturan),
                'mapel' => $b['mapel'],
                'rombel' => $rombel,
            ];
            $sebelum = $b['rata'];

            foreach ($b['mapel'] as $m) {
                $nilaiMapel[$m['nama']]['kkm'] = (float) $m['kkm'];
                $nilaiMapel[$m['nama']]['nilai'][$i] = $m['nilai'] === null ? null : (float) $m['nilai'];
            }
        }

        $akhir = $baris === [] ? null : $baris[array_key_last($baris)];
        $kolom = array_column($baris, 'indeks');
        // Ketuntasan hanya dari mapel yang sudah dinilai, sama seperti laporan lembaga.
        $dinilai = array_filter($akhir['mapel'] ?? [], fn (array $m): bool => $m['nilai'] !== null);
        $radar = $akhir === null ? ['sumbu' => [], 'santri' => [], 'kelas' => []] : $this->radar($kelas, $akhir);

        return [
            'santri_id' => $id,
            'nama' => $s->nama ?? ($akhir['rombel'][$id]['nama'] ?? '–'),
            'nis' => $s?->nis,
            'nisn' => $s?->nisn,
            'jalur' => $kelas->tipe_rombel,
            'kelas' => $kelas->nama,
            'program' => $kelas->program?->value,
            'maks' => IndeksSemester::maks($kelas->tipe_rombel, $kelas->program),
            'final' => $akhir !== null && $akhir['final'],
            'kpi' => [
                'rata' => $akhir['rata'] ?? null,
                'perubahan' => $akhir !== null && count($baris) > 1 && $akhir['rata'] !== null && $baris[count($baris) - 2]['rata'] !== null
                    ? round($akhir['rata'] - $baris[count($baris) - 2]['rata'], 2) : null,
                'tuntas_persen' => $dinilai === [] ? null
                    : round(count(array_filter($dinilai, fn (array $m): bool => $m['nilai'] >= $m['kkm'])) * 100 / count($dinilai), 1),
                'alpa' => array_sum(array_column($baris, 'alpa')),
                'ews' => $akhir['ews']['status'] ?? 'hijau',
            ],
            'semester' => array_map(fn (array $b): array => array_diff_key($b, ['mapel' => 1, 'rombel' => 1]), $baris),
            'tren' => ['label' => array_column($baris, 'label'), 'santri' => array_column($baris, 'rata'), 'kelas' => array_column($baris, 'rata_kelas')],
            'radar' => $radar,
            'tabel' => [
                'kolom' => array_map(fn (int $i): string => "Sem {$i}", $kolom),
                'baris' => array_map(fn (string $nama, array $m): array => [
                    'nama' => $nama, 'kkm' => $m['kkm'], 'nilai' => array_map(fn (int $i): ?float => $m['nilai'][$i] ?? null, $kolom),
                ], array_keys($nilaiMapel), array_values($nilaiMapel)),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $akhir
     * @return array{sumbu: list<string>, santri: list<float|null>, kelas: list<float|null>}
     */
    private function radar(Kelas $kelas, array $akhir): array
    {
        $santri = $kelas_ = [];

        foreach ($akhir['mapel'] as $m) {
            if ($m['nilai'] !== null) {
                $santri[AnalitikHasilBelajar::rumpun($kelas->tipe_rombel, $m)][] = (float) $m['nilai'];
            }
        }

        foreach ($akhir['rombel'] as $b) {
            foreach ($b['mapel'] as $m) {
                if ($m['nilai'] !== null) {
                    $kelas_[AnalitikHasilBelajar::rumpun($kelas->tipe_rombel, $m)][] = (float) $m['nilai'];
                }
            }
        }

        $sumbu = array_keys($santri);

        return [
            'sumbu' => $sumbu,
            'santri' => array_map(fn (string $k): ?float => AnalitikHasilBelajar::rata($santri[$k]), $sumbu),
            'kelas' => array_map(fn (string $k): ?float => AnalitikHasilBelajar::rata($kelas_[$k] ?? []), $sumbu),
        ];
    }
}
