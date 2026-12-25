<?php

namespace App\Queries\Akademik;

use App\Enums\RumpunMapel;
use App\Enums\Semester;
use App\Enums\StatusKehadiran;
use App\Enums\StatusKelasSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\MapelIntegrasi;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\PengaturanRapor;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Support\Akademik\HitungNilai;
use App\Support\Akademik\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rekap nilai satu kelas per semester untuk rapor & legger (SPEC §6.3): semua mapel, nilai rapor
 * (setelah remedial), predikat, ketuntasan, rata-rata, peringkat, dan rekap kehadiran.
 *
 * Sumber tunggal (D-139): nilai mapel umum hanya diinput di rombel formal. Rapor pondok membacanya dari rombel
 * formal tiap santri pada tahun ajaran setara, di bagian terpisah dengan rata-rata sendiri; rata-rata dan
 * peringkat pondok tetap dari mapel pondok saja.
 *
 * @phpstan-import-type Khs from LembarNilai
 *
 * @phpstan-type MapelRapor array{mapel_kelas_id: int, mapel_id: int, kode: string, nama: string, nama_arab: string|null, nama_inggris: string|null, kelompok: string, bidang: array{nama: string, nama_arab: string|null, nama_inggris: string|null, urutan: int}|null, kkm: int, final: bool, pengampu: string|null}
 * @phpstan-type NilaiRapor array{nilai: float|null, predikat: string|null, predikat_label: string|null, predikat_arab: string|null, tuntas: bool|null, deskripsi: string|null, khs?: Khs|null}
 * @phpstan-type UmumRapor array{mapel_id: int, nama: string, nama_arab: string|null, rombel: string, kkm: int, final: bool, nilai: float|null, predikat: string|null, predikat_label: string|null, predikat_arab: string|null, tuntas: bool|null, deskripsi: string|null}
 * @phpstan-type SantriRapor array{santri_id: int, nis: string, nisn: string|null, nama: string, nilai: array<int, NilaiRapor>, jumlah: float, rata: float|null, peringkat: int|null, tuntas_semua: bool, kehadiran: array{sakit: int, izin: int, alpa: int}, umum: list<UmumRapor>, rata_umum: float|null}
 * @phpstan-type Rekap array{kelas: Kelas, semester: Semester, tahun_ajaran: TahunAjaran, pengaturan: PengaturanRapor, mapel: list<MapelRapor>, santri: list<SantriRapor>, semua_final: bool, unit: Unit|null, wali: Pegawai|null}
 */
final class DataRapor
{
    public function __construct(private readonly LembarNilai $lembar) {}

    /** @return Rekap */
    public function kelas(Kelas $kelas, Semester $semester): array
    {
        $ta = TahunAjaran::query()->withoutGlobalScopes()->findOrFail($kelas->tahun_ajaran_id);
        $pengaturan = PengaturanRapor::untukUnit($kelas->unit_id);

        $daftarMk = MapelKelas::query()->withoutGlobalScopes()
            ->where('kelas_id', $kelas->id)
            ->with(['mapel' => fn ($query) => $query->withoutGlobalScopes()->with(['bidangStudi' => fn ($q) => $q->withoutGlobalScopes()]), 'pengampu' => fn ($query) => $query->withoutGlobalScopes()->with('user')])
            ->get()
            ->sortBy(fn (MapelKelas $mk): string => sprintf('%s-%03d-%03d-%s', $mk->mapel->kelompok->value === 'diniyah' ? '0' : '1', $mk->mapel->bidangStudi->urutan ?? 0, $mk->mapel->urutan ?? 0, $mk->mapel->nama))
            ->values();

        $mapel = [];
        $santri = [];

        foreach ($this->lembar->santri($kelas->id) as $s) {
            $santri[$s['id']] = [
                'santri_id' => $s['id'],
                'nis' => $s['nis'],
                'nisn' => null,
                'nama' => $s['nama'],
                'nilai' => [],
                'jumlah' => 0.0,
                'rata' => null,
                'peringkat' => null,
                'tuntas_semua' => true,
                'kehadiran' => ['sakit' => 0, 'izin' => 0, 'alpa' => 0],
                'umum' => [],
                'rata_umum' => null,
            ];
        }

        $pondok = $kelas->tipe_rombel === TipeRombel::PondokTmi;
        $umum = $pondok ? $this->nilaiUmum($ta, $semester, array_keys($santri), $pengaturan) : [];
        $rujukan = $pondok ? MapelIntegrasi::rujukanNilai(array_values($daftarMk->pluck('mapel_id')->all()), $ta->nama) : [];
        $indukRujukan = array_merge([], ...array_values($rujukan));

        foreach ($umum as $id => $baris) {
            // Mapel yang sudah menjadi rujukan mapel pondok tidak ditampilkan dua kali.
            $tampil = array_values(array_filter($baris, fn (array $u): bool => ! in_array($u['mapel_id'], $indukRujukan, true)));
            $angka = array_values(array_filter(array_column($tampil, 'nilai'), fn (?float $n): bool => $n !== null));
            $santri[$id]['umum'] = $tampil;
            $santri[$id]['rata_umum'] = $angka === [] ? null : HitungNilai::bulat(array_sum($angka) / count($angka));
        }

        $semuaFinal = $daftarMk->isNotEmpty();
        $bekal = $this->lembar->bekal($daftarMk, $semester);

        foreach ($daftarMk as $mk) {
            $lembar = $this->lembar->untuk($mk, $semester, $bekal);

            if (isset($rujukan[$mk->mapel_id])) {
                $terkait = [];

                foreach ($umum as $id => $baris) {
                    foreach ($baris as $u) {
                        if (in_array($u['mapel_id'], $rujukan[$mk->mapel_id], true)) {
                            $terkait[] = $u['final'];
                            $santri[$id]['nilai'][$mk->id] = [
                                'nilai' => $u['nilai'], 'predikat' => $u['predikat'], 'predikat_label' => $u['predikat_label'],
                                'predikat_arab' => $u['predikat_arab'], 'tuntas' => $u['tuntas'], 'deskripsi' => $u['deskripsi'], 'khs' => null,
                            ];
                        }
                    }
                }

                $lembar['final'] = $terkait !== [] && ! in_array(false, $terkait, true);
                $lembar['baris'] = [];
            }

            $semuaFinal = $semuaFinal && $lembar['final'];

            $mapel[] = [
                'mapel_kelas_id' => $mk->id,
                'mapel_id' => $mk->mapel_id,
                'kode' => $mk->mapel->kode,
                'nama' => $mk->mapel->nama,
                'nama_arab' => $mk->mapel->nama_arab,
                'nama_inggris' => $mk->mapel->nama_inggris,
                'kelompok' => $mk->mapel->kelompok->value,
                'bidang' => $mk->mapel->bidangStudi === null ? null : ['nama' => $mk->mapel->bidangStudi->nama, 'nama_arab' => $mk->mapel->bidangStudi->nama_arab, 'nama_inggris' => $mk->mapel->bidangStudi->nama_inggris, 'urutan' => $mk->mapel->bidangStudi->urutan],
                'kkm' => $lembar['kkm'],
                'final' => $lembar['final'],
                'pengampu' => $mk->pengampu?->user?->name,
            ];

            foreach ($lembar['baris'] as $b) {
                if (! isset($santri[$b['santri_id']])) {
                    continue;
                }

                $santri[$b['santri_id']]['nilai'][$mk->id] = self::nilaiRapor($b, $pengaturan);
            }

            foreach ($santri as $id => $s) {
                if (isset($s['nilai'][$mk->id]) && $s['nilai'][$mk->id]['tuntas'] !== true) {
                    $santri[$id]['tuntas_semua'] = false;
                }
            }
        }

        // NISN & kehadiran sekaligus.
        $ids = array_keys($santri);
        $nisn = DB::table('santri')->whereIn('id', $ids === [] ? [0] : $ids)->pluck('nisn', 'id');
        [$mulai, $selesai] = self::rentangSemester($ta, $semester);
        $hadir = DB::table('absensi_harian')
            ->whereIn('santri_id', $ids === [] ? [0] : $ids)
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->whereIn('status', [StatusKehadiran::Sakit->value, StatusKehadiran::Izin->value, StatusKehadiran::Alpa->value])
            ->whereNull('deleted_at')
            ->groupBy('santri_id', 'status')
            ->selectRaw('santri_id, status, count(*) as jumlah')
            ->get();

        foreach ($hadir as $h) {
            $santri[(int) $h->santri_id]['kehadiran'][(string) $h->status] = (int) $h->jumlah;
        }

        $rata = [];

        foreach ($santri as $id => &$s) {
            $s['nisn'] = $nisn[$id] ?? null;
            $angka = array_values(array_filter(array_column($s['nilai'], 'nilai'), fn (?float $n): bool => $n !== null));
            $s['jumlah'] = HitungNilai::bulat(array_sum($angka));
            $s['rata'] = $angka === [] ? null : HitungNilai::bulat(array_sum($angka) / count($angka));
            $rata[$id] = $s['rata'];
        }
        unset($s);

        foreach (HitungNilai::peringkat($rata) as $id => $peringkat) {
            $santri[$id]['peringkat'] = $peringkat;
        }

        return [
            'kelas' => $kelas,
            'semester' => $semester,
            'tahun_ajaran' => $ta,
            'pengaturan' => $pengaturan,
            'mapel' => $mapel,
            'santri' => array_values($santri),
            'semua_final' => $semuaFinal,
            'unit' => Unit::query()->withoutGlobalScopes()->with('kepala')->find($kelas->unit_id),
            'wali' => $kelas->wali_kelas_id === null ? null : Pegawai::query()->withoutGlobalScopes()->with('user')->find($kelas->wali_kelas_id),
        ];
    }

    /**
     * Snapshot isi rapor satu santri (disimpan di rapor.data saat final agar rapor tidak berubah
     * walau master data berubah kemudian).
     *
     * @param  Rekap  $rekap
     * @return array<string, mixed>
     */
    public function snapshot(array $rekap, int $santriId): array
    {
        $baris = collect($rekap['santri'])->firstWhere('santri_id', $santriId);

        if ($baris === null) {
            return [];
        }

        $kelas = $rekap['kelas'];
        $unit = $rekap['unit'];
        $wali = $rekap['wali'];
        $mapel = [];

        foreach ($rekap['mapel'] as $m) {
            $n = $baris['nilai'][$m['mapel_kelas_id']] ?? null;
            $mapel[] = [
                'mapel_id' => $m['mapel_id'],
                'nama' => $m['nama'],
                'nama_arab' => $m['nama_arab'],
                'nama_inggris' => $m['nama_inggris'] ?? null,
                'kelompok' => $m['kelompok'],
                'bidang' => $m['bidang'] ?? null,
                'kkm' => $m['kkm'],
                'nilai' => $n['nilai'] ?? null,
                'khs' => $n['khs'] ?? null,
                'predikat' => $n['predikat'] ?? null,
                'predikat_label' => $n['predikat_label'] ?? null,
                'predikat_arab' => $n['predikat_arab'] ?? null,
                'tuntas' => $n['tuntas'] ?? null,
                'deskripsi' => $n['deskripsi'] ?? null,
            ];
        }

        return [
            'santri' => ['nis' => $baris['nis'], 'nisn' => $baris['nisn'], 'nama' => $baris['nama']],
            'kelas' => ['nama' => $kelas->nama, 'tingkat' => $kelas->tingkat],
            'unit' => ['kode' => $unit?->kode, 'nama' => $unit?->nama, 'npsn' => $unit?->npsn, 'kepala' => $unit?->kepala?->name],
            'tahun_ajaran' => $rekap['tahun_ajaran']->nama,
            'semester' => $rekap['semester']->value,
            'wali_kelas' => $wali?->user?->name,
            'mapel' => $mapel,
            'jumlah' => $baris['jumlah'],
            'rata' => $baris['rata'],
            'peringkat' => $baris['peringkat'],
            'jumlah_santri' => count($rekap['santri']),
            'tuntas_semua' => $baris['tuntas_semua'],
            'kehadiran' => $baris['kehadiran'],
            'umum' => $baris['umum'],
            'rata_umum' => $baris['rata_umum'],
        ];
    }

    /**
     * Nilai mapel umum terintegrasi dari rombel formal tiap santri pada tahun ajaran setara (baca-saja).
     * Tahun ajaran dicocokkan lewat nama karena unit pondok dan formal punya id masing-masing.
     *
     * @param  list<int>  $santriIds
     * @return array<int, list<UmumRapor>> santri_id => mapel umum
     */
    private function nilaiUmum(TahunAjaran $ta, Semester $semester, array $santriIds, PengaturanRapor $pengaturan): array
    {
        $anggota = DB::table('kelas_santri as ks')->join('kelas as k', 'k.id', '=', 'ks.kelas_id')
            ->whereIn('ks.santri_id', $santriIds)->where('ks.status', '!=', StatusKelasSantri::Pindah->value)
            ->where('ks.tipe_rombel', TipeRombel::Formal->value)->whereNull('k.deleted_at')->whereIn('k.tahun_ajaran_id', Periode::setara($ta->id))
            ->pluck('k.id', 'ks.santri_id')->map(fn (mixed $id): int => (int) $id);

        $daftar = MapelKelas::query()->withoutGlobalScopes()->whereIn('kelas_id', $anggota->unique()->values()->all())
            ->whereHas('mapel', fn ($q) => $q->withoutGlobalScopes()->whereNull('deleted_at')->where('rumpun', RumpunMapel::UmumTerintegrasi->value)->where('is_kokurikuler', false))
            ->with(['mapel' => fn ($q) => $q->withoutGlobalScopes()])->get()
            ->sortBy(fn (MapelKelas $mk): string => sprintf('%03d-%s', $mk->mapel->urutan ?? 0, $mk->mapel->nama));
        $bekal = $this->lembar->bekal($daftar, $semester);
        $hasil = [];

        foreach ($daftar as $mk) {
            $lembar = $this->lembar->untuk($mk, $semester, $bekal);

            foreach ($lembar['baris'] as $b) {
                if ($anggota->get($b['santri_id']) !== $mk->kelas_id) {
                    continue;
                }

                $hasil[$b['santri_id']][] = [
                    'mapel_id' => $mk->mapel_id,
                    'nama' => $mk->mapel->nama,
                    'nama_arab' => $mk->mapel->nama_arab,
                    'rombel' => $lembar['kelas']->nama,
                    'kkm' => $lembar['kkm'],
                    'final' => $lembar['final'],
                    ...self::nilaiRapor($b, $pengaturan),
                ];
            }
        }

        return $hasil;
    }

    /**
     * @param  array{rapor: float|null, tuntas: bool|null, deskripsi: string|null, ...}  $b
     * @return NilaiRapor
     */
    private static function nilaiRapor(array $b, PengaturanRapor $pengaturan): array
    {
        $predikat = HitungNilai::predikat($b['rapor'], $pengaturan->predikat ?? PengaturanRapor::PREDIKAT_BAWAAN);

        return [
            'nilai' => $b['rapor'],
            'predikat' => $predikat['kode'] ?? null,
            'predikat_label' => $predikat['label'] ?? null,
            'predikat_arab' => $predikat['label_arab'] ?? null,
            'tuntas' => $b['tuntas'],
            'deskripsi' => $b['deskripsi'],
            'khs' => $b['khs'] ?? null,
        ];
    }

    /**
     * Rentang tanggal semester: Ganjil = 6 bulan pertama TA, Genap = sisanya.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function rentangSemester(TahunAjaran $ta, Semester $semester): array
    {
        $mulai = CarbonImmutable::parse($ta->mulai);
        $selesai = CarbonImmutable::parse($ta->selesai);
        $tengah = $mulai->addMonthsNoOverflow(6);

        return $semester === Semester::Ganjil ? [$mulai, $tengah->subDay()] : [$tengah, $selesai];
    }
}
