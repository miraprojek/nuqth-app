<?php

namespace App\Queries\Kurikulum;

use App\Enums\JalurKurikulum;
use App\Enums\Ketercapaian;
use App\Enums\Semester;
use App\Enums\StatusRencanaAjar;
use App\Models\Kelas;
use App\Models\MapelKelas;
use App\Models\RencanaAjar;
use App\Models\Silabus;
use App\Models\TahunAjaran;
use Illuminate\Support\Facades\DB;

/**
 * Capaian silabus & target pertemuan dari jurnal mengajar (Tahap 12B, D-143). Satuan hitung = satu mapel di satu
 * rombel; semua kelompok (jalur, bidang studi, mapel, guru, rombel) menjumlahkan satuan yang sama.
 *
 * Rombel dicocokkan lewat nama tahun ajaran (tiap unit punya baris sendiri). Pembagi 0 → persen null, bukan galat.
 *
 * @phpstan-type Hitung array{butir: int, tuntas: int, sebagian: int, target: int, terlaksana: int}
 * @phpstan-type Baris array{label: string, ket: string|null, butir: int, tuntas: int, sebagian: int, target: int, terlaksana: int, persen_butir: int|null, persen_pertemuan: int|null}
 * @phpstan-type Ringkasan array{total: Baris, hishoh: int, mapel_kelas: int, rencana_disetujui: int, pekan: int, jalur: list<Baris>, bidang: list<Baris>, mapel: list<Baris>, guru: list<Baris>, rombel: list<Baris>}
 */
final class CapaianKurikulum
{
    public const PEKAN_BAWAAN = 11;

    public function __construct(private readonly PetaSilabus $peta) {}

    /** Pekan efektif per semester (pengaturan); selalu minimal 1. */
    public static function pekanEfektif(): int
    {
        return max(1, (int) pengaturan('kurikulum.pekan_efektif', self::PEKAN_BAWAAN));
    }

    /**
     * Rombel yang tampak mengikuti cakupan pengguna; $pegawaiId membatasi ke mapel yang diampu guru itu.
     *
     * @return Ringkasan
     */
    public function ringkas(string $tahunAjaran, Semester $semester, ?JalurKurikulum $jalur = null, ?int $pegawaiId = null): array
    {
        $kelas = Kelas::query()->with(['unit' => fn ($q) => $q->withoutGlobalScopes()])
            ->whereIn('tahun_ajaran_id', TahunAjaran::query()->withoutGlobalScopes()->where('nama', $tahunAjaran)->select('id'))
            ->orderByDesc('tipe_rombel')->orderBy('unit_id')->orderBy('program')->orderBy('tingkat')->orderBy('nama')->get()
            ->filter(fn (Kelas $k): bool => $jalur === null || JalurKurikulum::dariKelas($k) === $jalur)->keyBy('id');
        $urutan = array_flip($kelas->keys()->all());

        // Mapel 0 SKS (terintegrasi) tidak punya pertemuan sendiri, jadi tidak dihitung.
        $ajar = MapelKelas::query()->withoutGlobalScopes()
            ->with(['mapel' => fn ($q) => $q->withoutGlobalScopes()->with('bidangStudi'), 'pengampu' => fn ($q) => $q->withoutGlobalScopes()->with('user')])
            ->whereIn('kelas_id', $kelas->keys()->all())
            ->when($pegawaiId !== null, fn ($q) => $q->where('pegawai_id', $pegawaiId))
            ->get()->filter(fn (MapelKelas $m): bool => $m->mapel->bobot_sks !== 0)
            ->sortBy(fn (MapelKelas $m): int => $urutan[$m->kelas_id])->values();

        $ids = $ajar->pluck('id')->all();
        $this->peta->muat($tahunAjaran, array_values($ajar->pluck('mapel_id')->unique()->all()));
        $slot = DB::table('jadwal')->whereIn('mapel_kelas_id', $ids)->groupBy('mapel_kelas_id')->selectRaw('mapel_kelas_id, count(*) as n')->pluck('n', 'mapel_kelas_id');
        $jurnal = DB::table('jurnal_mengajar as j')->join('jadwal as d', 'd.id', '=', 'j.jadwal_id')
            ->whereNull('j.deleted_at')->where('j.semester', $semester->value)->whereIn('d.mapel_kelas_id', $ids);
        $terlaksana = (clone $jurnal)->groupBy('d.mapel_kelas_id')->selectRaw('d.mapel_kelas_id as mk, count(*) as n')->pluck('n', 'mk');
        $tercatat = [];

        foreach ((clone $jurnal)->join('jurnal_mengajar_butir as b', 'b.jurnal_mengajar_id', '=', 'j.id')
            ->where('j.ketercapaian', '<>', Ketercapaian::Belum->value)
            ->groupBy('d.mapel_kelas_id', 'b.silabus_butir_id')
            ->selectRaw('d.mapel_kelas_id as mk, b.silabus_butir_id as butir, max(j.ketercapaian = ?) as tuntas', [Ketercapaian::Tuntas->value])->get() as $b) {
            $tercatat[(int) $b->mk][(int) $b->butir] = (bool) $b->tuntas;
        }

        $pekan = self::pekanEfektif();
        $kosong = ['butir' => 0, 'tuntas' => 0, 'sebagian' => 0, 'target' => 0, 'terlaksana' => 0];
        $total = $kosong;
        $kelompok = ['jalur' => [], 'bidang' => [], 'mapel' => [], 'guru' => [], 'rombel' => []];
        $hishoh = 0;

        foreach ($ajar as $m) {
            $k = $kelas[$m->kelas_id];
            $j = JalurKurikulum::dariKelas($k);
            $peta = $this->peta->untuk($m->mapel_id, $tahunAjaran, $j, $k->tingkat, $semester);
            $jam = $peta['silabus']->hishoh_per_pekan ?? (int) ($slot[$m->id] ?? 0);
            $status = array_intersect_key($tercatat[$m->id] ?? [], array_flip($peta['butir']->modelKeys()));
            $tuntas = count(array_filter($status));
            $hitung = [
                'butir' => $peta['butir']->count(),
                'tuntas' => $tuntas,
                'sebagian' => count($status) - $tuntas,
                'target' => self::target($peta['silabus'], $semester, $jam, $pekan),
                'terlaksana' => (int) ($terlaksana[$m->id] ?? 0),
            ];
            $hishoh += $jam;
            $total = self::tambah($total, $hitung);

            foreach ([
                'jalur' => [$j->value, $j->getLabel(), null],
                'bidang' => [$m->mapel->bidang_studi_id ?? 0, $m->mapel->bidangStudi->nama ?? 'Tanpa bidang studi', $j->tipeRombel()->getLabel()],
                'mapel' => [$m->mapel_id, $m->mapel->nama, $k->unit->kode],
                'guru' => [$m->pegawai_id ?? 0, $m->pengampu?->nama() ?? 'Belum ada pengampu', null],
                'rombel' => [$k->id, $k->nama, $k->unit->kode.' · '.$j->getLabel()],
            ] as $jenis => [$kunci, $label, $ket]) {
                $kelompok[$jenis][$kunci] = ['label' => $label, 'ket' => $ket, 'hitung' => self::tambah($kelompok[$jenis][$kunci]['hitung'] ?? $kosong, $hitung)];
            }
        }

        return [
            'total' => self::baris('Semua', null, $total),
            'hishoh' => $hishoh,
            'mapel_kelas' => count($ids),
            'rencana_disetujui' => RencanaAjar::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereIn('mapel_kelas_id', $ids)
                ->where('semester', $semester->value)->where('status', StatusRencanaAjar::Disetujui->value)->distinct()->count('mapel_kelas_id'),
            'pekan' => $pekan,
            'jalur' => self::daftar($kelompok['jalur']),
            'bidang' => self::daftar($kelompok['bidang'], true),
            'mapel' => self::daftar($kelompok['mapel'], true),
            'guru' => self::daftar($kelompok['guru'], true),
            'rombel' => self::daftar($kelompok['rombel']),
        ];
    }

    /** Target pertemuan semester: isian silabus, atau hishoh per pekan × pekan efektif (0 = belum dapat dihitung). */
    public static function target(?Silabus $silabus, Semester $semester, int $hishoh, int $pekan): int
    {
        return $silabus?->target($semester) ?? $hishoh * $pekan;
    }

    /** Persen 0–100; null bila pembaginya kosong. */
    public static function persen(int $capai, int $dari): ?int
    {
        return $dari <= 0 ? null : min(100, (int) round($capai / $dari * 100));
    }

    /**
     * @param  Hitung  $a
     * @param  Hitung  $b
     * @return Hitung
     */
    private static function tambah(array $a, array $b): array
    {
        return [
            'butir' => $a['butir'] + $b['butir'], 'tuntas' => $a['tuntas'] + $b['tuntas'], 'sebagian' => $a['sebagian'] + $b['sebagian'],
            'target' => $a['target'] + $b['target'], 'terlaksana' => $a['terlaksana'] + $b['terlaksana'],
        ];
    }

    /**
     * @param  array<int|string, array{label: string, ket: string|null, hitung: Hitung}>  $kelompok
     * @return list<Baris>
     */
    private static function daftar(array $kelompok, bool $menurutNama = false): array
    {
        $hasil = array_values(array_map(fn (array $b): array => self::baris($b['label'], $b['ket'], $b['hitung']), $kelompok));

        if ($menurutNama) {
            usort($hasil, fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));
        }

        return $hasil;
    }

    /**
     * @param  Hitung  $h
     * @return Baris
     */
    private static function baris(string $label, ?string $ket, array $h): array
    {
        return ['label' => $label, 'ket' => $ket, ...$h, 'persen_butir' => self::persen($h['tuntas'], $h['butir']), 'persen_pertemuan' => self::persen($h['terlaksana'], $h['target'])];
    }
}
