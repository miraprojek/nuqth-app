<?php

namespace App\Queries\Akademik;

use App\Enums\Semester;
use App\Enums\StatusKehadiran;
use App\Enums\StatusKelasSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\KomponenNilai;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Nilai;
use App\Models\PengaturanRapor;
use App\Models\Penilaian;
use App\Models\Remedial;
use App\Models\TahunAjaran;
use App\Support\Akademik\HitungKhs;
use App\Support\Akademik\HitungNilai;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lembar nilai satu mapel-kelas per semester: komponen berlaku + bobot, santri, angka, nilai akhir,
 * remedial, dan ketuntasan. Satu sumber untuk grid input, finalisasi, rapor, dan legger (SPEC §6.3).
 *
 * Rombel `pondok_tmi` (Tahap 12D-1, D-166): nilai akhir = KHS (PH + NK + ASTS + ASAS berbobot, {@see HitungKhs}) sehingga
 * angka rapor pondok = Nilai Akhir KHS. Komponen dipetakan ke kolom KHS lewat Pengaturan Rapor; NK otomatis dari absensi.
 *
 * @phpstan-type Komponen array{id: int, kode: string, nama: string, nama_arab: string|null, bobot: int}
 * @phpstan-type Khs array{mentah: array<string, float|null>, bobot: array<string, int|float>, sumbangan: array<string, float>, akhir: float, nk_dinilai: bool, nk_otomatis: bool}
 * @phpstan-type Baris array{santri_id: int, nis: string, nama: string, nilai: array<int, float|null>, deskripsi: string|null, akhir: float|null, lengkap: bool, remedial: float|null, rapor: float|null, tuntas: bool|null, khs: Khs|null}
 * @phpstan-type AturKhs array{bobot: array<string, int>, pemetaan: array<string, list<string>>, kolom: array<int, string>, tak_terpetakan: list<string>}
 * @phpstan-type Bekal array{kelas: Collection<int, Kelas>, mapel: Collection<int, Mapel>, penilaian: Collection<int, Penilaian>, santri: array<int, list<array{id: int, nis: string, nama: string}>>, nilai: Collection<int|string, Collection<int, stdClass>>, remedial: Collection<int|string, Collection<int, stdClass>>, komponen: Collection<int|string, \Illuminate\Database\Eloquent\Collection<int, KomponenNilai>>, atur: Collection<int, PengaturanRapor>}
 * @phpstan-type Lembar array{mapel_kelas: MapelKelas, kelas: Kelas, mapel: Mapel, semester: Semester, tahun_ajaran_id: int, komponen: list<Komponen>, kkm: int, penilaian: Penilaian|null, final: bool, baris: list<Baris>, khs: AturKhs|null}
 */
final class LembarNilai
{
    /** @var array<string, array<int, array{hari: int, alpa: int}>> memo absensi per kelas-semester */
    private array $absensi = [];

    /**
     * Semua baris basis data yang dibutuhkan untuk() bagi sekumpulan mapel-kelas, dalam jumlah kueri tetap (D-246).
     *
     * @param  iterable<MapelKelas>  $daftar
     * @return Bekal
     */
    public function bekal(iterable $daftar, Semester $semester): array
    {
        $mk = collect($daftar);
        $ids = $mk->pluck('id')->all();
        $kelas = Kelas::query()->withoutGlobalScopes()->whereIn('id', $mk->pluck('kelas_id')->unique()->values())->get()->keyBy('id');
        $unit = $kelas->pluck('unit_id')->unique()->values();

        return [
            'kelas' => $kelas,
            'mapel' => Mapel::query()->withoutGlobalScopes()->whereIn('id', $mk->pluck('mapel_id')->unique()->values())->get()->keyBy('id'),
            'penilaian' => Penilaian::query()->whereIn('mapel_kelas_id', $ids)->where('semester', $semester->value)->get()->keyBy('mapel_kelas_id'),
            'santri' => $kelas->map(fn (Kelas $k): array => $this->santri($k->id))->all(),
            'nilai' => Nilai::query()->whereIn('mapel_kelas_id', $ids)->where('semester', $semester->value)->orderBy('id')
                ->toBase()->get(['mapel_kelas_id', 'santri_id', 'komponen_nilai_id', 'angka', 'deskripsi'])->groupBy('mapel_kelas_id'),
            'remedial' => Remedial::query()->whereIn('mapel_kelas_id', $ids)->where('semester', $semester->value)
                ->toBase()->get(['mapel_kelas_id', 'santri_id', 'nilai_akhir'])->groupBy('mapel_kelas_id'),
            'komponen' => KomponenNilai::query()->withoutGlobalScopes()->whereIn('unit_id', $unit)->orderBy('urutan')->orderBy('id')->get()->groupBy('unit_id'),
            'atur' => $unit->mapWithKeys(fn (int $id): array => [$id => PengaturanRapor::untukUnit($id)]),
        ];
    }

    /**
     * @param  Bekal|null  $bekal  dari bekal(), bila banyak mapel dibaca berurutan
     * @return Lembar
     */
    public function untuk(MapelKelas $mk, Semester $semester, ?array $bekal = null): array
    {
        $bekal ??= $this->bekal([$mk], $semester);
        $kelas = $bekal['kelas'][$mk->kelas_id] ?? throw (new ModelNotFoundException)->setModel(Kelas::class, [$mk->kelas_id]);
        $mapel = $bekal['mapel'][$mk->mapel_id] ?? throw (new ModelNotFoundException)->setModel(Mapel::class, [$mk->mapel_id]);
        $penilaian = $bekal['penilaian'][$mk->id] ?? null;
        $final = $penilaian?->isFinal() ?? false;

        $komponen = $this->komponen($mapel, $final ? $penilaian->bobot : null, $bekal['komponen'][$kelas->unit_id] ?? new EloquentCollection);
        $kkm = $final && $penilaian->kkm !== null ? $penilaian->kkm : $mapel->kkm;

        $santri = $bekal['santri'][$kelas->id];
        $ids = array_column($santri, 'id');
        $anggota = array_flip($ids);
        $peta = [];
        $deskripsi = [];

        foreach ($bekal['nilai'][$mk->id] ?? [] as $n) {
            if (! isset($anggota[$n->santri_id])) {
                continue;
            }

            $peta[$n->santri_id][$n->komponen_nilai_id] = $n->angka === null ? null : (float) $n->angka;

            if ($n->deskripsi !== null && $n->deskripsi !== '') {
                $deskripsi[$n->santri_id] = $n->deskripsi;
            }
        }

        $remedial = collect($bekal['remedial'][$mk->id] ?? [])
            ->pluck('nilai_akhir', 'santri_id')
            ->map(fn (mixed $v): float => (float) $v)
            ->all();

        $bobot = [];

        foreach ($komponen as $k) {
            $bobot[$k['id']] = $k['bobot'];
        }

        // Nilai final sebelum 12D-1 (tanpa snapshot KHS) tetap memakai rumus lama agar angka historis tidak bergeser.
        $pakaiKhs = $kelas->tipe_rombel === TipeRombel::PondokTmi && (! $final || $penilaian->khs !== null);
        $khs = $pakaiKhs ? $this->aturKhs($bekal['atur'][$kelas->unit_id], $komponen, $final ? $penilaian->khs : null) : null;
        $hadir = $khs === null ? [] : $this->absensi($kelas, $semester, $ids);
        $baris = [];

        foreach ($santri as $s) {
            $angka = [];

            foreach ($komponen as $k) {
                $angka[$k['id']] = $peta[$s['id']][$k['id']] ?? null;
            }

            $nilaiKhs = $khs === null ? null : self::khs($angka, $khs, $hadir[$s['id']] ?? ['hari' => 0, 'alpa' => 0]);
            $hasil = $khs === null ? HitungNilai::akhir($angka, $bobot) : self::hasilKhs($nilaiKhs, $khs['bobot']);
            $rem = $remedial[$s['id']] ?? null;
            $rapor = $rem !== null && $hasil['akhir'] !== null ? max($hasil['akhir'], $rem) : $hasil['akhir'];

            $baris[] = [
                'santri_id' => $s['id'],
                'nis' => $s['nis'],
                'nama' => $s['nama'],
                'nilai' => $angka,
                'deskripsi' => $deskripsi[$s['id']] ?? null,
                'akhir' => $hasil['akhir'],
                'lengkap' => $hasil['lengkap'],
                'remedial' => $rem,
                'rapor' => $rapor,
                'tuntas' => HitungNilai::tuntas($rapor, $kkm),
                'khs' => $nilaiKhs,
            ];
        }

        return [
            'mapel_kelas' => $mk,
            'kelas' => $kelas,
            'mapel' => $mapel,
            'semester' => $semester,
            'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
            'komponen' => $komponen,
            'kkm' => $kkm,
            'penilaian' => $penilaian,
            'final' => $final,
            'baris' => $baris,
            'khs' => $khs === null ? null : [...$khs, 'tak_terpetakan' => self::takTerpetakan($komponen, $khs['kolom'], $peta)],
        ];
    }

    /**
     * Bobot & pemetaan KHS (snapshot saat final, selain itu dari Pengaturan Rapor unit) + peta komponen_id → kolom.
     *
     * @param  list<Komponen>  $komponen
     * @param  array<string, mixed>|null  $snapshot
     * @return array{bobot: array<string, int>, pemetaan: array<string, list<string>>, kolom: array<int, string>}
     */
    private function aturKhs(PengaturanRapor $atur, array $komponen, ?array $snapshot): array
    {
        $bobot = isset($snapshot['bobot']) ? array_map('intval', $snapshot['bobot']) : $atur->khsBobot();
        $pemetaan = isset($snapshot['pemetaan']) ? $snapshot['pemetaan'] : $atur->khsPemetaan();
        $kolom = [];

        foreach ($komponen as $k) {
            foreach ($pemetaan as $kol => $kode) {
                if (in_array($k['kode'], $kode, true)) {
                    $kolom[$k['id']] = $kol;
                    break;
                }
            }
        }

        return ['bobot' => $bobot, 'pemetaan' => $pemetaan, 'kolom' => $kolom];
    }

    /**
     * @param  array<int, float|null>  $angka
     * @param  array{bobot: array<string, int>, kolom: array<int, string>}  $khs
     * @param  array{hari: int, alpa: int}  $hadir
     * @return Khs|null
     */
    private static function khs(array $angka, array $khs, array $hadir): ?array
    {
        $isi = array_fill_keys(HitungKhs::KOLOM, []);

        foreach ($khs['kolom'] as $id => $kol) {
            $isi[$kol][] = $angka[$id] ?? null;
        }

        $mentah = array_map(HitungKhs::rerata(...), $isi);

        if ($mentah['ph'] === null && $mentah['asts'] === null && $mentah['asas'] === null) {
            return null; // lembar belum diisi: jangan tampilkan 0
        }

        $otomatis = $mentah['nk'] === null;
        $mentah['nk'] ??= HitungKhs::nilaiKehadiran($hadir['hari'], $hadir['alpa']);

        return [...HitungKhs::akhir($mentah, $khs['bobot']), 'nk_otomatis' => $otomatis];
    }

    /**
     * Bentuk hasil seperti HitungNilai::akhir: lengkap = tiap kolom PH/ASTS/ASAS berbobot sudah terisi.
     *
     * @param  Khs|null  $nilai
     * @param  array<string, int>  $bobot
     * @return array{akhir: float|null, lengkap: bool}
     */
    private static function hasilKhs(?array $nilai, array $bobot): array
    {
        if ($nilai === null) {
            return ['akhir' => null, 'lengkap' => false];
        }

        $lengkap = true;

        foreach (['ph', 'asts', 'asas'] as $kol) {
            if ($bobot[$kol] > 0 && $nilai['mentah'][$kol] === null) {
                $lengkap = false;
            }
        }

        return ['akhir' => $nilai['akhir'], 'lengkap' => $lengkap];
    }

    /**
     * Nama komponen yang berisi nilai tetapi tidak dipetakan ke kolom KHS mana pun (ditampilkan sebagai peringatan, tidak dihitung diam-diam).
     *
     * @param  list<Komponen>  $komponen
     * @param  array<int, string>  $kolom
     * @param  array<int, array<int, float|null>>  $peta
     * @return list<string>
     */
    private static function takTerpetakan(array $komponen, array $kolom, array $peta): array
    {
        $hasil = [];

        foreach ($komponen as $k) {
            if (isset($kolom[$k['id']])) {
                continue;
            }

            foreach ($peta as $nilai) {
                if (($nilai[$k['id']] ?? null) !== null) {
                    $hasil[] = $k['nama'];
                    break;
                }
            }
        }

        return $hasil;
    }

    /**
     * Rekap hari tercatat & alpa absensi harian semester itu, per santri (memo per kelas-semester).
     *
     * @param  list<int>  $ids
     * @return array<int, array{hari: int, alpa: int}>
     */
    private function absensi(Kelas $kelas, Semester $semester, array $ids): array
    {
        $kunci = $kelas->id.':'.$semester->value;

        if (isset($this->absensi[$kunci])) {
            return $this->absensi[$kunci];
        }

        $ta = TahunAjaran::query()->withoutGlobalScopes()->find($kelas->tahun_ajaran_id);

        if ($ta === null || $ids === []) {
            return $this->absensi[$kunci] = [];
        }

        [$mulai, $selesai] = DataRapor::rentangSemester($ta, $semester);
        $hasil = [];

        $rekap = DB::table('absensi_harian')
            ->whereIn('santri_id', $ids)
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->whereNull('deleted_at')
            ->groupBy('santri_id')
            ->selectRaw('santri_id, count(distinct tanggal) as hari, count(distinct case when status = ? then tanggal end) as alpa', [StatusKehadiran::Alpa->value])
            ->get();

        foreach ($rekap as $r) {
            $hasil[(int) $r->santri_id] = ['hari' => (int) $r->hari, 'alpa' => (int) $r->alpa];
        }

        return $this->absensi[$kunci] = $hasil;
    }

    /**
     * Komponen aktif unit yang berlaku untuk kelompok mapel. Bila sudah final, bobot memakai snapshot.
     *
     * @param  array<int|string, int>|null  $snapshot  komponen_id => bobot
     * @param  EloquentCollection<int, KomponenNilai>  $semua  komponen unit termasuk yang nonaktif dan terhapus
     * @return list<Komponen>
     */
    private function komponen(Mapel $mapel, ?array $snapshot, EloquentCollection $semua): array
    {
        $hasil = [];

        foreach ($semua as $k) {
            if ($snapshot === null ? $k->trashed() || ! $k->is_aktif || ! $k->berlakuUntuk($mapel->kelompok) : ! array_key_exists($k->id, $snapshot)) {
                continue;
            }

            $hasil[] = [
                'id' => $k->id,
                'kode' => $k->kode,
                'nama' => $k->nama,
                'nama_arab' => $k->nama_arab,
                'bobot' => $snapshot !== null ? (int) $snapshot[$k->id] : $k->bobot,
            ];
        }

        return $hasil;
    }

    /**
     * Anggota kelas (aktif maupun yang sudah naik/lulus dari kelas ini — nilai lama tetap terbaca).
     *
     * @return list<array{id: int, nis: string, nama: string}>
     */
    public function santri(int $kelasId): array
    {
        return DB::table('kelas_santri')
            ->join('santri', 'santri.id', '=', 'kelas_santri.santri_id')
            ->where('kelas_santri.kelas_id', $kelasId)
            ->where('kelas_santri.status', '!=', StatusKelasSantri::Pindah->value)
            ->whereNull('santri.deleted_at')
            ->orderBy('santri.nama')
            ->distinct()
            ->get(['santri.id', 'santri.nis', 'santri.nama'])
            ->map(fn (object $r): array => ['id' => (int) $r->id, 'nis' => (string) $r->nis, 'nama' => (string) $r->nama])
            ->all();
    }
}
