<?php

namespace App\Queries\Kepribadian;

use App\Enums\Kebiasaan;
use App\Enums\Semester;
use App\Enums\StatusProfilPotensi;
use App\Enums\StatusRapor;
use App\Enums\TingkatPrestasi;
use App\Enums\TipeRombel;
use App\Models\EkskulAnggota;
use App\Models\Kamar;
use App\Models\Kelas;
use App\Models\LaporanKepribadian;
use App\Models\Pegawai;
use App\Models\PotensiHasil;
use App\Models\PotensiProfil;
use App\Models\PrestasiSantri;
use App\Models\Rapor;
use App\Models\Santri;
use App\Queries\Akademik\DataRapor;
use App\Queries\Pembinaan\ProgresTahfidz;
use App\Queries\Rapor\DataRaporPondok;
use App\Support\Akademik\AnggotaRombel;
use App\Support\Akademik\Periode;
use App\Support\Bahasa\SkalaPredikat;
use App\Support\Dokumen\FotoSantriPdf;
use App\Support\Dokumen\KopLembaga;
use App\Support\Dokumen\NomorPegawai;
use App\Support\Potensi\PenyusunProfil;
use App\Support\Potensi\PersetujuanPotensi;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Isi Laporan Kepribadian satu santri satu semester (Tahap 12E-3): label dan angka siap cetak, supaya bisa dibekukan apa adanya saat terbit.
 *
 * DILARANG membaca konseling, kasus BK, laporan perundungan, UKS, hasil IQ, atau penalaran (D-068, D-196). Pelanggaran hanya jumlah dan
 * poin tanpa uraian, dan isi potensi dipilih per kunci, tidak pernah disalin utuh.
 */
final class DataLaporanKepribadian
{
    /** Baris prestasi yang dicetak; sisanya disebut jumlahnya supaya laporan tetap maksimal 3 halaman. */
    public const MAKS_PRESTASI = 10;

    public function __construct(private readonly ProgresTahfidz $tahfidz) {}

    /** @return array<string, mixed> */
    public function untuk(Santri $s, Kelas $kelas, Semester $semester, ?LaporanKepribadian $l): array
    {
        // ProgresTahfidz membaca kelas santri; dimuat di sini supaya cetak massal tidak lazy load.
        $s->loadMissing('kelas');
        $ta = $kelas->tahunAjaran;
        [$mulai, $selesai] = DataRapor::rentangSemester($ta, $semester);
        $hari = [$mulai->toDateString(), $selesai->toDateString()];
        $setara = Periode::setara($ta->id);
        // Laporan semester lama bisa diterbitkan ulang: rombel dan kamar mengikuti periode laporan, bukan keadaan hari ini.
        $rombel = [...array_filter(AnggotaRombel::perTipe($s), fn (Kelas $k): bool => in_array($k->tahun_ajaran_id, $setara, true)), $kelas->tipe_rombel->value => $kelas];
        $kamar = Kamar::query()->withoutGlobalScopes()->with(['musyrif' => fn ($q) => $q->withoutGlobalScopes()->with('user'), 'gedung'])
            ->find(DB::table('kamar_penghuni')->where('santri_id', $s->id)->where('mulai', '<=', $hari[1])
                ->where(fn (Builder $q) => $q->whereNull('selesai')->orWhere('selesai', '>=', $hari[0]))->orderByDesc('mulai')->orderByDesc('id')->value('kamar_id'));
        $wali = Pegawai::query()->withoutGlobalScopes()->with('user')->find($kelas->wali_kelas_id);
        $kop = KopLembaga::untuk($kelas->unit);

        return [
            'versi' => 1,
            'kop' => $kop,
            'periode' => ['tahun' => $ta->nama, 'semester' => $semester->getLabel()],
            'identitas' => [
                'nama' => $s->nama, 'nis' => $s->nis, 'nisn' => $s->nisn, 'jk' => $s->jk->getLabel(), 'foto' => FotoSantriPdf::dataUri($s),
                'kelas' => $kelas->nama, 'pondok' => ($rombel[TipeRombel::PondokTmi->value] ?? null)?->nama, 'formal' => ($rombel[TipeRombel::Formal->value] ?? null)?->nama,
                'asrama' => $kamar?->labelLengkap(),
            ],
            'pejabat' => [
                'musyrif' => ['nama' => $kamar?->musyrif?->nama(), 'nomor' => NomorPegawai::label($kamar?->musyrif?->niy)],
                'wali_kelas' => ['nama' => $wali?->nama(), 'nomor' => NomorPegawai::label($wali?->niy)],
                'kepala' => ['jabatan' => $kop['jabatan'], 'nama' => $kop['kepala'], 'nomor' => NomorPegawai::label($kop['nomor'])],
            ],
            'tanggal' => DataRaporPondok::tanggal(now(), $kop['kota'])['id'],
            'kehadiran' => $this->kehadiran($s->id, $hari, [$mulai->startOfDay(), $selesai->endOfDay()]),
            'asrama' => $this->asrama($s->id, $hari),
            'kebiasaan' => $this->kebiasaan($s->id, $hari),
            'tahfidz' => $this->hafalan($s, $hari),
            'akhlak' => $this->akhlak($s->id, $kelas->id, $setara, $semester, [$mulai->startOfDay(), $selesai->endOfDay()]),
            'prestasi' => $this->prestasi($s->id, $hari),
            'talenta' => ['ekskul' => $this->ekskul($s->id, $setara, $semester, $mulai), 'amanah' => $l?->amanah, 'catatan' => $l?->catatan_talenta, 'potensi' => $this->potensi($s->id, $setara, $semester)],
            'catatan' => ['musyrif' => $l?->catatan_musyrif, 'wali_kelas' => $l?->catatan_wali_kelas],
        ];
    }

    /**
     * @param  array{0: string, 1: string}  $hari
     * @param  array{0: CarbonInterface, 1: CarbonInterface}  $waktu
     * @return array<string, int|float|null>
     */
    private function kehadiran(int $id, array $hari, array $waktu): array
    {
        $n = $this->hitung(DB::table('absensi_harian')->whereNull('deleted_at')->where('santri_id', $id)->whereBetween('tanggal', $hari));
        $datang = DB::table('kedatangan_santri')->whereNull('deleted_at')->where('santri_id', $id)->whereBetween('waktu_datang', $waktu);

        return [...self::kosong(['hadir', 'sakit', 'izin', 'alpa', 'dispensasi']), ...$n, 'persen' => self::persen(($n['hadir'] ?? 0) + ($n['dispensasi'] ?? 0), array_sum($n)),
            'kembali' => (clone $datang)->count(), 'terlambat' => $datang->where('terlambat', true)->count()];
    }

    /**
     * @param  array{0: string, 1: string}  $hari
     * @return array<string, int|float|null>
     */
    private function asrama(int $id, array $hari): array
    {
        $n = $this->hitung(DB::table('presensi_asrama')->where('santri_id', $id)->whereBetween('tanggal', $hari));

        return [...self::kosong(['hadir', 'izin', 'sakit', 'pulang', 'alpa']), ...$n, 'persen' => self::persen($n['hadir'] ?? 0, array_sum($n))];
    }

    /**
     * @param  array{0: string, 1: string}  $hari
     * @return array{hari: int, butir: list<array{label: string, nilai: float}>}
     */
    private function kebiasaan(int $id, array $hari): array
    {
        $kolom = Kebiasaan::kolom();
        $r = DB::table('kebiasaan_harian')->where('santri_id', $id)->whereBetween('tanggal', $hari)
            ->selectRaw('COUNT(*) AS hari, '.implode(', ', array_map(fn (string $k): string => "SUM({$k}) AS {$k}", $kolom)))->first();
        $jumlah = (int) ($r->hari ?? 0);

        return ['hari' => $jumlah, 'butir' => $jumlah === 0 ? [] : array_map(fn (Kebiasaan $k): array => ['label' => $k->getLabel(), 'nilai' => round((int) $r->{$k->value} * 100 / $jumlah, 1)], Kebiasaan::cases())];
    }

    /**
     * @param  array{0: string, 1: string}  $hari
     * @return array<string, mixed>
     */
    private function hafalan(Santri $s, array $hari): array
    {
        $c = $this->tahfidz->daftar(collect([$s]))[$s->id];
        $setoran = fn (): Builder => DB::table('setoran_hafalan')->whereNull('setoran_hafalan.deleted_at')->where('setoran_hafalan.santri_id', $s->id)->whereBetween('setoran_hafalan.tanggal', $hari);
        $r = $setoran()->selectRaw("COUNT(*) AS jumlah, SUM(jenis = 'ziyadah') AS ziyadah, SUM(jenis = 'murajaah') AS murajaah, SUM(jenis = 'tasmi') AS tasmi, SUM(IF(jenis = 'ziyadah' AND lulus = 1, jumlah_ayat, 0)) AS ayat_baru, SUM(lulus) AS lulus, AVG(nilai_kelancaran) AS kelancaran, AVG(nilai_tajwid) AS tajwid")->first();
        $int = fn (string $k): int => (int) ($r->{$k} ?? 0);

        return [
            'juz_penuh' => $c['juz_penuh'], 'ayat_hafal' => $c['ayat_hafal'], 'persen_total' => $c['persen_total'], 'target' => $c['target'], 'persen_target' => $c['persen_target'],
            'jumlah' => $int('jumlah'), 'ziyadah' => $int('ziyadah'), 'murajaah' => $int('murajaah'), 'tasmi' => $int('tasmi'), 'ayat_baru' => $int('ayat_baru'), 'lulus' => $int('lulus'),
            'kelancaran' => $int('jumlah') === 0 ? null : round((float) $r->kelancaran, 1), 'tajwid' => $int('jumlah') === 0 ? null : round((float) $r->tajwid, 1),
            'rekaman' => $setoran()->join('setoran_audio as a', 'a.setoran_hafalan_id', '=', 'setoran_hafalan.id')->whereNull('a.deleted_at')->count(),
        ];
    }

    /**
     * Predikat dari rapor yang sudah final atau terbit; rombel laporan ini didahulukan.
     *
     * @param  list<int>  $ta
     * @param  array{0: CarbonInterface, 1: CarbonInterface}  $waktu
     * @return array{predikat: list<array{label: string, huruf: string, nilai: string}>, sikap: string|null, pelanggaran: array{jumlah: int, poin: int}}
     */
    private function akhlak(int $id, int $kelasId, array $ta, Semester $semester, array $waktu): array
    {
        $rapor = Rapor::query()->withoutGlobalScope('unit')->where('santri_id', $id)->whereIn('tahun_ajaran_id', $ta)->where('semester', $semester->value)
            ->where('status', '!=', StatusRapor::Draft->value)->get()->sortBy(fn (Rapor $r): int => $r->kelas_id === $kelasId ? 0 : 1);
        $nilai = $rapor->first(fn (Rapor $r): bool => array_filter($r->kepribadian ?? []) !== [])->kepribadian ?? [];
        $predikat = [];

        foreach (DataRaporPondok::KEPRIBADIAN as $kunci => $label) {
            if (isset(SkalaPredikat::SKALA[$nilai[$kunci] ?? ''])) {
                $predikat[] = ['label' => $label['id'], 'huruf' => $nilai[$kunci], 'nilai' => SkalaPredikat::SKALA[$nilai[$kunci]]['id']];
            }
        }

        // Hanya dua angka ini yang dibaca dari pelanggaran; uraian dan pelapornya tidak pernah diambil.
        $p = DB::table('pelanggaran')->whereNull('deleted_at')->where('santri_id', $id)->where('status', 'tercatat')->whereBetween('waktu', $waktu)->selectRaw('COUNT(*) AS jumlah, COALESCE(SUM(poin), 0) AS poin')->first();

        return ['predikat' => $predikat, 'sikap' => $rapor->first(fn (Rapor $r): bool => $r->predikat_sikap !== null)?->predikat_sikap?->getLabel(), 'pelanggaran' => ['jumlah' => (int) ($p->jumlah ?? 0), 'poin' => (int) ($p->poin ?? 0)]];
    }

    /**
     * @param  array{0: string, 1: string}  $hari
     * @return array{total: int, daftar: list<array<string, string|null>>, rekap: list<array{tingkat: string, jumlah: int}>}
     */
    private function prestasi(int $id, array $hari): array
    {
        $tingkat = array_reverse(TingkatPrestasi::cases());
        $semua = PrestasiSantri::query()->withoutGlobalScope('unit')->where('santri_id', $id)->where('status', 'tercatat')->whereBetween('tanggal', $hari)->orderByDesc('tanggal')->get()
            ->sortBy(fn (PrestasiSantri $p): int => (int) array_search($p->tingkat, $tingkat, true))->values();

        return [
            'total' => $semua->count(),
            'daftar' => $semua->take(self::MAKS_PRESTASI)->map(fn (PrestasiSantri $p): array => ['judul' => $p->judul, 'bidang' => $p->bidang->getLabel(), 'tingkat' => $p->tingkat->getLabel(),
                'peringkat' => $p->peringkat, 'penyelenggara' => $p->penyelenggara, 'tanggal' => $p->tanggal->translatedFormat('j M Y')])->values()->all(),
            'rekap' => array_values(array_filter(array_map(fn (TingkatPrestasi $t): array => ['tingkat' => $t->getLabel(), 'jumlah' => $semua->where('tingkat', $t)->count()], $tingkat), fn (array $r): bool => $r['jumlah'] > 0)),
        ];
    }

    /**
     * @param  list<int>  $ta
     * @return list<array{nama: string, peran: string, nilai: string|null}>
     */
    private function ekskul(int $id, array $ta, Semester $semester, CarbonInterface $mulai): array
    {
        return EkskulAnggota::query()->with('ekskul')->where('santri_id', $id)->whereIn('tahun_ajaran_id', $ta)
            ->where(fn ($q) => $q->whereNull('keluar_pada')->orWhere('keluar_pada', '>=', $mulai->toDateString()))->whereHas('ekskul')->orderBy('id')->get()
            ->map(fn (EkskulAnggota $e): array => ['nama' => $e->ekskul->nama, 'peran' => EkskulAnggota::PERAN[$e->peran] ?? $e->peran, 'nilai' => $semester === Semester::Ganjil ? $e->nilai_ganjil : $e->nilai_genap])->values()->all();
    }

    /**
     * Ringkasan dari profil yang disetujui BK (§B8, D-196). EQ dan SQ hanya bila persetujuan walinya masih berlaku. Tanpa skor, tanpa penalaran, tanpa IQ.
     *
     * @param  list<int>  $ta
     * @return array{sumber: list<string>, kecerdasan: list<string>, profil: string|null, gaya_belajar: string|null, eq: list<string>, sq: list<string>, saran: list<string>}|null
     */
    private function potensi(int $id, array $ta, Semester $semester): ?array
    {
        $p = PotensiProfil::query()->withoutGlobalScope('unit')->where('santri_id', $id)->whereIn('tahun_ajaran_id', $ta)->where('semester', '<=', $semester->value)
            ->where('status', StatusProfilPotensi::DisetujuiBk->value)->orderByDesc('semester')->orderByDesc('disetujui_at')->first();

        if ($p === null) {
            return null;
        }

        $nama = PenyusunProfil::namaDimensi($p);
        $ada = array_values(array_filter(['KM', 'EQ', 'SQ'], fn (string $j): bool => isset($p->ringkasan[strtolower($j)])));
        $sumber = array_values(array_filter($ada, fn (string $j): bool => PersetujuanPotensi::aktif($id, $j)));

        if ($sumber === []) {
            return null;
        }

        $label = fn (string $j, string $kunci): array => ! in_array($j, $sumber, true) ? []
            : array_values(array_filter(array_map(fn (string $k): ?string => $nama[strtolower($j)][$k] ?? null, $p->ringkasan[strtolower($j)][$kunci] ?? [])));

        return [
            'sumber' => $sumber,
            'kecerdasan' => $label('KM', 'dominan'),
            'profil' => in_array('KM', $sumber, true) ? ($p->ringkasan['km']['label_profil'] ?? null) : null,
            'gaya_belajar' => in_array('KM', $sumber, true) ? ($p->ringkasan['km']['gaya_belajar'] ?? null) : null,
            'eq' => $label('EQ', 'kekuatan'), 'sq' => $label('SQ', 'kekuatan'),
            // Rekomendasi profil bisa lahir dari gabungan sumber; bila ada yang tidak diizinkan, pakai rekomendasi KM saja.
            'saran' => $ada === $sumber ? array_values(array_filter(array_map(fn (string $b): ?string => $p->ringkasan['rekomendasi'][$b][0] ?? null, ['belajar', 'kegiatan', 'penjurusan']))) : $this->saranKm($p, $sumber),
        ];
    }

    /**
     * @param  list<string>  $sumber
     * @return list<string>
     */
    private function saranKm(PotensiProfil $p, array $sumber): array
    {
        $r = in_array('KM', $sumber, true) ? (PotensiHasil::query()->withoutGlobalScope('unit')->find($p->hasil_km_id)?->narasi['rekomendasi'][0] ?? null) : null;

        return $r === null ? [] : ["{$r['nama']}: {$r['belajar']}", "{$r['nama']}: {$r['ekskul']}"];
    }

    /** @return array<string, int> status → jumlah */
    private function hitung(Builder $q): array
    {
        return $q->groupBy('status')->selectRaw('status, COUNT(*) AS n')->pluck('n', 'status')->map(fn (mixed $n): int => (int) $n)->all();
    }

    /**
     * @param  list<string>  $kunci
     * @return array<string, int>
     */
    private static function kosong(array $kunci): array
    {
        return array_fill_keys($kunci, 0);
    }

    private static function persen(int $n, int|float $total): ?float
    {
        return $total > 0 ? round($n * 100 / $total, 1) : null;
    }
}
