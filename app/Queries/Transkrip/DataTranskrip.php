<?php

namespace App\Queries\Transkrip;

use App\Enums\KelompokMapel;
use App\Enums\ModeNihai;
use App\Enums\ProgramTmi;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusRapor;
use App\Enums\StatusSkl;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\NilaiUjianSekolah;
use App\Models\PengaturanIjazah;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\Santri;
use App\Models\Skl;
use App\Models\Unit;
use App\Queries\Rapor\DataRaporFormal;
use App\Queries\Rapor\DataRaporPondok;
use App\Support\Akademik\BidangPondok;
use App\Support\Analitik\IndeksSemester;
use App\Support\Bahasa\SkalaPredikat;
use App\Support\Dokumen\KopLembaga;
use App\Support\Transkrip\HitungTranskrip;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Isi Transkrip Pondok TMI (12/6 semester, tiga bahasa) dan Transkrip Formal (Sem 1–6 + Ujian Sekolah), Tahap 12D-2.
 * Sumbernya hanya rapor final/terbit; semester yang belum ada tampil "–" dan tidak ikut rata-rata. Hanya membaca data.
 */
final class DataTranskrip
{
    private const KELOMPOK_PILIHAN = 'pilihan';

    public function __construct(private readonly DataRaporPondok $pondok, private readonly NilaiKelasAkhir $akhir) {}

    /**
     * @return array<string, mixed>|null null bila belum ada rapor final pada jalur & unit ini
     */
    public function untuk(Santri $santri, Unit $unit, TipeRombel $jalur, ?CarbonInterface $lulus = null): ?array
    {
        $santri->loadMissing('wali'); // dibaca DataRaporPondok::santri(); pemanggil boleh mengirim santri dari daftar
        [$semester, $terakhir] = $this->semester($santri, $unit, $jalur);

        if ($terakhir === null) {
            return null;
        }

        $lulus ??= self::tanggalLulus($santri, $unit, $jalur);
        $maks = IndeksSemester::maks($jalur, $terakhir->program);
        $mapel = HitungTranskrip::gabung($semester);
        $nihai = $jalur === TipeRombel::PondokTmi ? $this->akhir->nihai($santri->id, $unit->id, $terakhir->tahun_ajaran_id) : [];

        if ($nihai !== [] && PengaturanIjazah::untukUnit($unit->id)->mode_nihai === ModeNihai::SemesterAkhir) {
            foreach ($mapel as $i => $m) {
                if (($n = self::nilaiMapel($nihai, $m['mapel_ids'])) !== null) {
                    $mapel[$i]['nilai_semester'][$maks] = $n;
                    $semester[$maks] ??= []; // semester akhir terisi Niha'i walau rapornya belum ada
                }
            }

            $nihai = [];
        }

        $dasar = [
            'jalur' => $jalur->value,
            'program' => $jalur === TipeRombel::PondokTmi ? ($terakhir->program ?? ProgramTmi::Biasa)->value : null,
            'semester_maks' => $maks,
            'semester_terisi' => count($semester),
            'kelas' => $terakhir->nama,
            'tahun_ajaran' => $terakhir->tahunAjaran->nama,
            'program_keahlian' => $terakhir->program_keahlian,
            'konsentrasi_keahlian' => $terakhir->konsentrasi_keahlian,
            'tanggal_lulus' => $lulus?->toDateString(),
        ];

        return $jalur === TipeRombel::PondokTmi
            ? [...$dasar, ...$this->isiPondok($santri, $unit, $terakhir, $mapel, $maks, $nihai)]
            : [...$dasar, ...$this->isiFormal($santri, $unit, $mapel, $maks)];
    }

    /** Tanggal lulus dari SKL yang berlaku, selain itu dari riwayat rombel berstatus lulus. */
    public static function tanggalLulus(Santri $santri, Unit $unit, TipeRombel $jalur): ?Carbon
    {
        $skl = Skl::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('unit_id', $unit->id)->where('status', StatusSkl::Terbit->value)->latest('id')->first();

        return $skl->tanggal_lulus ?? KelasSantri::query()->where('santri_id', $santri->id)->where('tipe_rombel', $jalur->value)->where('status', StatusKelasSantri::Lulus->value)
            ->whereHas('kelas', fn ($q) => $q->withoutGlobalScopes()->where('unit_id', $unit->id))->latest('selesai')->first()?->selesai;
    }

    /** @return array{0: array<int, list<array<string, mixed>>>, 1: Kelas|null} indeks semester → mapel, dan rombel terakhir */
    private function semester(Santri $santri, Unit $unit, TipeRombel $jalur): array
    {
        $rapor = Rapor::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('unit_id', $unit->id)
            ->whereIn('status', [StatusRapor::Final->value, StatusRapor::Terbit->value])
            ->whereHas('kelas', fn ($q) => $q->withoutGlobalScopes()->where('tipe_rombel', $jalur->value))
            ->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()->with(['tahunAjaran' => fn ($t) => $t->withoutGlobalScopes()])])
            ->get()->sortBy(fn (Rapor $r): string => $r->kelas->tahunAjaran->nama.'-'.$r->semester->value);
        $hasil = [];

        foreach ($rapor as $r) {
            $smt = $r->semester->value;
            $indeks = IndeksSemester::dari($jalur, $unit->jenjang, $r->kelas->tingkat, $smt, $r->kelas->program);

            if ($indeks !== null && ($r->data['mapel'] ?? []) !== []) {
                $hasil[$indeks] = $r->data['mapel']; // tinggal kelas: tahun terbaru menggantikan tahun sebelumnya
                $terakhir = $r->kelas;
            }
        }

        return [$hasil, $terakhir ?? null];
    }

    /**
     * @param  list<array<string, mixed>>  $mapel
     * @param  array<int, float>  $nihai  mapel_id → nilai, hanya mode kolom terpisah
     * @return array<string, mixed>
     */
    private function isiPondok(Santri $santri, Unit $unit, Kelas $kelas, array $mapel, int $maks, array $nihai): array
    {
        $pengaturan = PengaturanRapor::untukUnit($unit->id);
        $bobot = PengaturanIjazah::untukUnit($unit->id)->bobot_rapor_nihai;
        $no = 0;
        $rapor = $ujian = $rata = [];

        $grup = array_map(function (array $g, int $i) use (&$no, &$rata, &$rapor, &$ujian, $pengaturan, $nihai, $bobot): array {
            return [
                'kode' => chr(65 + min($i, 25)), 'id' => $g['id'], 'ar' => $g['ar'], 'en' => $g['en'],
                'mapel' => array_map(function (array $m) use (&$no, &$rata, &$rapor, &$ujian, $pengaturan, $nihai, $bobot): array {
                    $rapor[] = $r = HitungTranskrip::rata($m['nilai_semester']);
                    $ujian[] = $n = self::nilaiMapel($nihai, $m['mapel_ids']);
                    $rata[] = $akhir = HitungTranskrip::nilaiAkhir($r, $n, $bobot);

                    return [
                        'no' => ++$no, 'nama' => $m['nama'],
                        'nama_arab' => ($m['nama_arab'] ?? null) ?: (BidangPondok::MAPEL[$m['nama']][0] ?? null),
                        'nama_inggris' => ($m['nama_inggris'] ?? null) ?: (BidangPondok::MAPEL[$m['nama']][1] ?? null),
                        'nilai' => $m['nilai_semester'], 'rata' => $r, 'huruf' => SkalaPredikat::untuk($akhir, $pengaturan->predikat)['huruf'] ?? null,
                        ...($nihai === [] ? [] : ['nihai' => $n, 'akhir' => $akhir]),
                    ];
                }, $g['mapel']),
            ];
        }, $g = BidangPondok::kelompok($mapel), array_keys($g));

        $praktik = $this->akhir->praktik($santri->id, $unit->id, $kelas->tahun_ajaran_id);
        $rataMapel = HitungTranskrip::rata($rata);
        // Satu komponen praktik berbobot sama dengan satu mapel (D-187).
        $rata = [...$rata, ...array_column(array_filter($praktik, fn (array $p): bool => $p['masuk_kumulatif']), 'nilai')];
        $kumulatif = HitungTranskrip::rata($rata);
        $identitas = $this->pondok->santri($santri, ['nama' => $santri->nama, 'nis' => $santri->nis, 'nisn' => $santri->nisn], $kelas);
        unset($identitas['foto'], $identitas['alamat'], $identitas['ayah'], $identitas['ibu']);

        return [
            'lembaga' => $this->pondok->lembaga($unit, $pengaturan),
            'santri' => $identitas,
            'kolom' => ($kelas->program ?? ProgramTmi::Biasa)->tingkat(),
            'grup' => $grup,
            'rata_semester' => self::perSemester($mapel, $maks),
            'rata' => $kumulatif,
            'predikat' => SkalaPredikat::untuk($kumulatif, $pengaturan->predikat),
            'ipk' => SkalaPredikat::ips($rata, $pengaturan->predikat),
            'legenda' => SkalaPredikat::legenda($pengaturan->predikat),
            // Kunci tambahan hanya ada bila datanya ada, supaya isi beku dan QR transkrip lama tidak berubah.
            ...($nihai === [] ? [] : ['bobot_rapor_nihai' => $bobot]),
            ...($praktik === [] ? [] : ['praktik' => array_map(fn (array $p): array => [...$p, 'predikat' => SkalaPredikat::untuk($p['nilai'], $pengaturan->predikat)], $praktik)]),
            ...($nihai === [] && $praktik === [] ? [] : ['rekap' => [
                'rata' => HitungTranskrip::rata($rapor), 'nihai' => HitungTranskrip::rata($ujian), 'akhir' => $rataMapel,
                'huruf' => SkalaPredikat::untuk($rataMapel, $pengaturan->predikat)['huruf'] ?? null,
            ]]),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $mapel
     * @return array<string, mixed>
     */
    private function isiFormal(Santri $santri, Unit $unit, array $mapel, int $maks): array
    {
        $bobot = PengaturanIjazah::untukUnit($unit->id)->bobot_rapor;
        $us = NilaiUjianSekolah::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('unit_id', $unit->id)
            ->where('jalur', TipeRombel::Formal->value)->orderBy('tahun_ajaran_id')->pluck('nilai', 'mapel_id');
        $grup = $akhir = [];
        $label = [];

        foreach (DataRaporFormal::KELOMPOK as $kode => $nama) {
            if ($kode === KelompokMapel::MuatanLokal->value) {
                $label[self::KELOMPOK_PILIHAN] = 'Mata Pelajaran Pilihan';
            }

            $label[$kode] = $nama;
        }

        foreach ($label as $kode => $nama) {
            $isi = array_values(array_filter($mapel, fn (array $m): bool => self::kelompok($m) === $kode));

            if ($isi === []) {
                continue;
            }

            $baris = [];

            foreach ($isi as $i => $m) {
                // Rapor Kurikulum Merdeka mencetak bilangan bulat; rata-rata dihitung dari angka yang tercetak supaya bisa diperiksa ulang.
                $nilai = array_map(fn (float $n): int => (int) round($n), $m['nilai_semester']);
                $rata = HitungTranskrip::rata($nilai);
                $ujian = array_filter(array_map(fn (int $id): mixed => $us[$id] ?? null, $m['mapel_ids']), fn (mixed $n): bool => $n !== null);
                $ujian = $ujian === [] ? null : (float) end($ujian);
                $akhir[] = $na = HitungTranskrip::nilaiAkhir($rata, $ujian, $bobot);
                $baris[] = ['no' => $i + 1, 'nama' => $m['nama'], 'nilai' => $nilai, 'rata' => $rata, 'us' => $ujian, 'akhir' => $na];
            }

            $grup[] = ['label' => chr(65 + count($grup)).'. '.$nama, 'mapel' => $baris];
        }

        $kop = KopLembaga::untuk($unit);

        return [
            'kop' => $kop,
            'smk' => $unit->jenjang->value === 'smk',
            'santri' => [
                'nama' => $santri->nama, 'nis' => $santri->nis, 'nisn' => $santri->nisn,
                'ttl' => trim(($santri->tempat_lahir ?? '').', '.($santri->tanggal_lahir?->translatedFormat('j F Y') ?? ''), ', '),
            ],
            'bobot_rapor' => $bobot,
            'grup' => $grup,
            'rata' => HitungTranskrip::rata($akhir),
        ];
    }

    /**
     * @param  array<int, float>  $nilai  mapel_id → nilai
     * @param  list<int>  $mapelIds
     */
    private static function nilaiMapel(array $nilai, array $mapelIds): ?float
    {
        $ada = array_intersect_key($nilai, array_flip($mapelIds));

        return $ada === [] ? null : end($ada);
    }

    /** @param array<string, mixed> $m */
    private static function kelompok(array $m): string
    {
        return preg_match('/\bpilihan\b/iu', (string) $m['nama']) === 1 ? self::KELOMPOK_PILIHAN : (string) ($m['kelompok'] ?? KelompokMapel::Umum->value);
    }

    /**
     * @param  list<array<string, mixed>>  $mapel
     * @return array<int, float|null>
     */
    private static function perSemester(array $mapel, int $maks): array
    {
        $hasil = [];

        for ($i = 1; $i <= $maks; $i++) {
            $hasil[$i] = HitungTranskrip::rata(array_map(fn (array $m): ?float => $m['nilai_semester'][$i] ?? null, $mapel));
        }

        return $hasil;
    }
}
