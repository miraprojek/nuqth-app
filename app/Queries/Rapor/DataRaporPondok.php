<?php

namespace App\Queries\Rapor;

use App\Enums\HubunganWali;
use App\Enums\JenisKelamin;
use App\Enums\Semester;
use App\Enums\StatusKehadiran;
use App\Enums\StatusRapor;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Queries\Akademik\DataRapor;
use App\Support\Akademik\BidangPondok;
use App\Support\Bahasa\SkalaPredikat;
use App\Support\Bahasa\Terbilang;
use App\Support\Dokumen\ArabPdf;
use App\Support\Dokumen\FotoSantriPdf;
use App\Support\Dokumen\KopLembaga;
use App\Support\Format\AngkaId;
use App\Support\Telepon;
use App\Support\Waktu\Hijriah;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Data Buku Rapor Pondok TMI per santri (Tahap 12D-1): sampul, data lembaga, identitas, PAS ID/AR/EN, ASTS, dan KHS.
 * Nilai PAS & KHS dari rapor beku (snapshot) bila sudah final, selain itu dihitung langsung (DRAF);
 * ASTS selalu langsung dari kolom ASTS KHS. Hanya membaca data.
 *
 * @phpstan-type Pejabat array{nama: string|null, niy: string|null}
 */
final class DataRaporPondok
{
    public const HURUF_ARAB = ['أ', 'ب', 'ج', 'د', 'هـ', 'و', 'ز', 'ح', 'ط', 'ي'];

    public const BULAN_ARAB = [1 => 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    public const KEPRIBADIAN = [
        'akhlak' => ['id' => 'Akhlak', 'ar' => 'الأخلاق', 'en' => 'Conduct'],
        'kedisiplinan' => ['id' => 'Kedisiplinan', 'ar' => 'الانضباط', 'en' => 'Discipline'],
        'kerajinan' => ['id' => 'Kerajinan', 'ar' => 'الاجتهاد', 'en' => 'Diligence'],
        'kebersihan' => ['id' => 'Kebersihan', 'ar' => 'النظافة', 'en' => 'Cleanliness'],
    ];

    public function __construct(
        private readonly DataRapor $data,
    ) {}

    /**
     * @param  list<int>|null  $santriIds  null = semua anggota rombel
     * @return list<array<string, mixed>>
     */
    public function kelas(Kelas $kelas, Semester $semester, ?array $santriIds = null): array
    {
        $pengaturan = PengaturanRapor::untukUnit($kelas->unit_id);
        $rekap = $this->data->kelas($kelas, $semester);
        $ta = $rekap['tahun_ajaran'];
        $ids = array_values(array_filter(array_column($rekap['santri'], 'santri_id'), fn (int $id): bool => $santriIds === null || in_array($id, $santriIds, true)));

        $tersimpan = Rapor::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->where('semester', $semester->value)->get()->keyBy('santri_id');
        $profil = Santri::query()->withoutGlobalScopes()->withTrashed()->with('wali')->whereIn('id', $ids === [] ? [0] : $ids)->get()->keyBy('id');
        $tengah = $this->kehadiranTengah($ta, $semester, $ids);
        $unit = Unit::query()->withoutGlobalScopes()->with('kepala')->find($kelas->unit_id);
        $lembaga = $this->lembaga($unit, $pengaturan);
        $wali = $this->pejabat(Pegawai::query()->withoutGlobalScopes()->with('user')->find($kelas->wali_kelas_id));
        $tanggal = self::tanggal($pengaturan->tanggal_rapor ?? now(), $lembaga['kota']);
        $hasil = [];

        foreach ($rekap['santri'] as $s) {
            if (! in_array($s['santri_id'], $ids, true)) {
                continue;
            }

            /** @var Rapor|null $r */
            $r = $tersimpan->get($s['santri_id']);
            $beku = $r !== null && $r->status !== StatusRapor::Draft && is_array($r->data) && $r->data !== [];
            $langsung = $this->data->snapshot($rekap, $s['santri_id']);
            $d = $beku ? $r->data : $langsung;
            $mapel = self::mapel($d['mapel'] ?? [], $pengaturan);
            $ast = self::mapelAsts($langsung['mapel'], $pengaturan);
            $nilai = array_column($mapel, 'nilai');

            $hasil[] = [
                'santri_id' => $s['santri_id'],
                'rapor_id' => $r?->id,
                'nomor' => $r?->nomor,
                'draf' => ! $beku,
                'final' => $beku,
                'status' => $r?->status,
                'santri' => $this->santri($profil->get($s['santri_id']), $s, $kelas),
                'kelas' => ['nama' => $kelas->nama, 'tingkat' => $kelas->tingkat],
                'tahun_ajaran' => $ta->nama,
                'semester' => $semester->value,
                'lembaga' => $lembaga,
                'grup' => self::grup($mapel),
                'jumlah' => ($d['rata'] ?? null) === null ? null : ($d['jumlah'] ?? null), // tanpa nilai: strip, bukan 0,00
                'rata' => $d['rata'] ?? null,
                'predikat_rata' => SkalaPredikat::untuk($d['rata'] ?? null, $pengaturan->predikat),
                'peringkat' => $pengaturan->tampilkan_peringkat ? ($d['peringkat'] ?? null) : null,
                'jumlah_santri' => $d['jumlah_santri'] ?? count($rekap['santri']),
                'ips' => SkalaPredikat::ips($nilai, $pengaturan->predikat),
                'tuntas' => count(array_filter($mapel, fn (array $m): bool => $m['tuntas'] === true)),
                'kehadiran' => $d['kehadiran'] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0],
                'umum' => $d['umum'] ?? [],
                'rata_umum' => $d['rata_umum'] ?? null,
                'kepribadian' => self::kepribadian($r?->kepribadian),
                'catatan' => ['id' => $r?->catatan_wali_kelas, 'ar' => $r?->catatan_bahasa['ar'] ?? null, 'en' => $r?->catatan_bahasa['en'] ?? null],
                'asts' => [
                    'grup' => self::grup($ast),
                    'rata' => self::rerata(array_column($ast, 'nilai')),
                    'predikat_rata' => SkalaPredikat::untuk(self::rerata(array_column($ast, 'nilai')), $pengaturan->predikat),
                    'kehadiran' => $tengah[$s['santri_id']] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0],
                    'terbit' => $r?->asts_diterbitkan_pada !== null,
                ],
                'khs' => [
                    'bobot' => self::bobotKhs($mapel, $pengaturan),
                    'contoh' => collect($mapel)->first(fn (array $m): bool => $m['khs'] !== null),
                    'jumlah_mapel' => count($mapel),
                    'dinilai' => count(array_filter($nilai, fn (?float $n): bool => $n !== null)),
                ],
                'wali_kelas' => $wali,
                'mudir' => $lembaga['mudir'],
                'tanggal' => $tanggal,
                'legenda' => SkalaPredikat::legenda($pengaturan->predikat),
            ];
        }

        return $hasil;
    }

    /** Angka tampilan rapor & KHS: selalu 2 desimal berkoma (71,90; 79,72). */
    public static function teks(?float $n): string
    {
        return AngkaId::nilai($n);
    }

    /** Terbilang kalimat ("Tujuh puluh satu koma sembilan"). */
    public static function terbilang(?float $n): string
    {
        if ($n === null) {
            return '';
        }

        return ucfirst(mb_strtolower(Terbilang::dari($n, 2)));
    }

    /**
     * @param  list<array<string, mixed>>  $mapel
     * @return list<array<string, mixed>>
     */
    private static function mapel(array $mapel, PengaturanRapor $pengaturan): array
    {
        return array_map(function (array $m) use ($pengaturan): array {
            $nilai = isset($m['nilai']) ? (float) $m['nilai'] : null;

            return [
                'nama' => (string) $m['nama'],
                'nama_arab' => ($m['nama_arab'] ?? null) ?: (BidangPondok::MAPEL[$m['nama']][0] ?? null),
                'nama_inggris' => ($m['nama_inggris'] ?? null) ?: (BidangPondok::MAPEL[$m['nama']][1] ?? null),
                'bidang' => $m['bidang'] ?? null,
                'kkm' => (int) $m['kkm'],
                'nilai' => $nilai,
                'teks' => self::teks($nilai),
                'terbilang' => self::terbilang($nilai),
                'predikat' => SkalaPredikat::untuk($nilai, $pengaturan->predikat),
                'tuntas' => $nilai === null ? null : $nilai >= (int) $m['kkm'],
                'merah' => $nilai !== null && $nilai < (int) $m['kkm'],
                'khs' => $m['khs'] ?? null,
            ];
        }, $mapel);
    }

    /**
     * ASTS = nilai mentah kolom ASTS KHS (langsung, belum final).
     *
     * @param  list<array<string, mixed>>  $mapel
     * @return list<array<string, mixed>>
     */
    private static function mapelAsts(array $mapel, PengaturanRapor $pengaturan): array
    {
        return self::mapel(array_map(fn (array $m): array => [...$m, 'nilai' => $m['khs']['mentah']['asts'] ?? null], $mapel), $pengaturan);
    }

    /**
     * Kelompokkan mapel per bidang studi (A. Bahasa Arab, B. Dirasah Islamiyah, C. Bahasa Inggris) dengan nomor urut berlanjut.
     *
     * @param  list<array<string, mixed>>  $mapel
     * @return list<array{kode: string, kode_ar: string, id: string|null, ar: string|null, en: string|null, mapel: list<array<string, mixed>>}>
     */
    private static function grup(array $mapel): array
    {
        $no = 0;

        return array_map(function (array $g, int $i) use (&$no): array {
            foreach ($g['mapel'] as $k => $m) {
                $g['mapel'][$k]['no'] = ++$no;
            }

            return ['kode' => chr(65 + min($i, 25)), 'kode_ar' => self::HURUF_ARAB[min($i, 9)], ...$g];
        }, $g = BidangPondok::kelompok($mapel), array_keys($g));
    }

    /**
     * Pembagian cetak: sampai $batas mapel satu halaman; lebih dari itu dua bagian (60% di halaman pertama, sisanya bersama
     * rekap & tanda tangan) supaya tidak pernah ada halaman yang hanya berisi tanda tangan/QR.
     *
     * @param  list<array<string, mixed>>  $grup
     * @return list<list<array<string, mixed>>>
     */
    public static function halaman(array $grup, int $batas = 20): array
    {
        $total = array_sum(array_map(fn (array $g): int => count($g['mapel']), $grup));

        if ($total <= $batas) {
            return [$grup];
        }

        $potong = (int) ceil($total * 0.6);
        $hasil = [[], []];
        $n = 0;

        foreach ($grup as $g) {
            $ambil = max(0, min($potong - $n, count($g['mapel'])));
            $n += count($g['mapel']);

            foreach ([array_slice($g['mapel'], 0, $ambil), array_slice($g['mapel'], $ambil)] as $h => $mapel) {
                if ($mapel !== []) {
                    $hasil[$h][] = [...$g, 'mapel' => $mapel];
                }
            }
        }

        return $hasil;
    }

    /**
     * Bobot KHS yang dipakai (snapshot final mapel pertama, selain itu pengaturan unit).
     *
     * @param  list<array<string, mixed>>  $mapel
     * @return array<string, int|float>
     */
    private static function bobotKhs(array $mapel, PengaturanRapor $pengaturan): array
    {
        foreach ($mapel as $m) {
            if (isset($m['khs']['bobot']) && ($m['khs']['nk_dinilai'] ?? true)) {
                return $m['khs']['bobot'];
            }
        }

        return $pengaturan->khsBobot();
    }

    /** @param list<float|null> $nilai */
    private static function rerata(array $nilai): ?float
    {
        $isi = array_values(array_filter($nilai, fn (?float $n): bool => $n !== null));

        return $isi === [] ? null : round(array_sum($isi) / count($isi), 2);
    }

    /**
     * @param  array<string, string|null>|null  $nilai  huruf A–E per aspek
     * @return list<array{id: string, ar: string, en: string, huruf: string|null, nilai_id: string|null, nilai_ar: string|null, nilai_en: string|null}>
     */
    private static function kepribadian(?array $nilai): array
    {
        $hasil = [];

        foreach (self::KEPRIBADIAN as $kunci => $label) {
            $huruf = $nilai[$kunci] ?? null;
            $skala = $huruf === null ? null : (SkalaPredikat::SKALA[$huruf] ?? null);
            $hasil[] = [...$label, 'huruf' => $huruf, 'nilai_id' => $skala['id'] ?? null, 'nilai_ar' => $skala['ar'] ?? null, 'nilai_en' => $skala['en'] ?? null];
        }

        return $hasil;
    }

    /**
     * Rekap sakit/izin/alpa dari awal semester sampai tengah semester (untuk ASTS).
     *
     * @param  list<int>  $ids
     * @return array<int, array{sakit: int, izin: int, alpa: int}>
     */
    private function kehadiranTengah(TahunAjaran $ta, Semester $semester, array $ids): array
    {
        [$mulai, $selesai] = DataRapor::rentangSemester($ta, $semester);
        $tengah = $mulai->addDays(intdiv((int) $mulai->diffInDays($selesai), 2));
        $hasil = [];

        $rekap = DB::table('absensi_harian')
            ->whereIn('santri_id', $ids === [] ? [0] : $ids)
            ->whereBetween('tanggal', [$mulai->toDateString(), $tengah->toDateString()])
            ->whereIn('status', [StatusKehadiran::Sakit->value, StatusKehadiran::Izin->value, StatusKehadiran::Alpa->value])
            ->whereNull('deleted_at')
            ->groupBy('santri_id', 'status')
            ->selectRaw('santri_id, status, count(*) as jumlah')
            ->get();

        foreach ($rekap as $h) {
            $hasil[(int) $h->santri_id] ??= ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
            $hasil[(int) $h->santri_id][(string) $h->status] = (int) $h->jumlah;
        }

        return $hasil;
    }

    /**
     * @param  array<string, mixed>  $baris  baris rekap DataRapor
     * @return array<string, mixed>
     */
    private function santri(?Santri $s, array $baris, Kelas $kelas): array
    {
        $wali = $s->wali ?? collect();
        $ortu = fn (HubunganWali $h): ?string => $wali->first(fn ($w): bool => $w->pivot?->hubungan === $h->value || $w->hubungan === $h)?->nama;
        $jk = [
            JenisKelamin::L->value => ['id' => 'Laki-laki', 'ar' => 'ذكر', 'en' => 'Male'],
            JenisKelamin::P->value => ['id' => 'Perempuan', 'ar' => 'أنثى', 'en' => 'Female'],
        ][$s?->jk?->value] ?? ['id' => '–', 'ar' => '–', 'en' => '–'];

        return [
            'nama' => $baris['nama'],
            'nama_arab' => $s?->nama_arab,
            'nis' => $baris['nis'],
            'nisn' => $baris['nisn'],
            'tempat_lahir' => $s?->tempat_lahir,
            'tanggal_lahir' => $s?->tanggal_lahir?->translatedFormat('j F Y'),
            'tanggal_lahir_en' => $s?->tanggal_lahir?->locale('en')->translatedFormat('F j, Y'),
            'jk' => $jk,
            'tahun_masuk' => $s?->tanggal_masuk?->year,
            'alamat' => $s === null ? null : (KopLembaga::alamat($s->alamat, $s->only(['desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_pos'])) ?: null),
            'ayah' => $ortu(HubunganWali::Ayah),
            'ibu' => $ortu(HubunganWali::Ibu),
            'kelas' => $kelas->nama,
            'foto' => $s === null ? null : FotoSantriPdf::dataUri($s),
        ];
    }

    /** @return array<string, mixed> */
    private function lembaga(?Unit $unit, PengaturanRapor $pengaturan): array
    {
        $identitas = $unit->identitas ?? [];
        $kop = $unit === null ? null : KopLembaga::untuk($unit);

        return [
            'nama' => (string) pengaturan('pondok.nama', 'Pondok Pesantren'),
            'nama_arab' => pengaturan('pondok.nama_arab'),
            'nama_inggris' => $pengaturan->nama_inggris_lembaga,
            'unit' => $unit?->nama,
            'npsn' => $unit?->npsn,
            'alamat' => $kop['alamat'] ?? (string) pengaturan('pondok.alamat', ''),
            'kontak' => $kop['kontak'] ?? '',
            'nsm' => $identitas['nss'] ?? null,
            'kota' => $identitas['kabupaten'] ?? (string) pengaturan('pondok.kota_ttd', ''),
            'telepon' => Telepon::tampil($identitas['telepon'] ?? (string) pengaturan('pondok.telepon', '')),
            'email' => $identitas['email'] ?? (string) pengaturan('pondok.email', ''),
            'website' => $identitas['website'] ?? null,
            'mudir' => ['nama' => $unit?->kepala?->name, 'niy' => $kop['nomor'] ?? null],
            'jabatan' => $pengaturan->jabatan_kepala ?: 'Mudir',
        ];
    }

    /** @return Pejabat */
    private function pejabat(?Pegawai $p): array
    {
        return ['nama' => $p?->user?->name, 'niy' => $p?->niy];
    }

    /** @return array{id: string, en: string, ar: string} */
    public static function tanggal(CarbonInterface $t, string $kota): array
    {
        $h = Hijriah::dari($t);
        $hijri = $h['hari'].' '.Hijriah::BULAN[$h['bulan']].' '.$h['tahun'];
        $kota = $kota !== '' ? $kota.', ' : '';

        return [
            'id' => $kota.$t->translatedFormat('j F Y').' M / '.$hijri.' H',
            'en' => $kota.$t->locale('en')->translatedFormat('F j, Y').' / '.$hijri.' AH',
            'ar' => ArabPdf::angkaArab($h['hari'].' ').Hijriah::BULAN_ARAB[$h['bulan']].' '.ArabPdf::angkaArab((string) $h['tahun']).' هـ / '
                .ArabPdf::angkaArab((string) $t->day).' '.self::BULAN_ARAB[(int) $t->month].' '.ArabPdf::angkaArab((string) $t->year).' م',
        ];
    }
}
