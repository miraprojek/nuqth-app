<?php

namespace App\Queries\Rapor;

use App\Enums\HubunganWali;
use App\Enums\JalurKurikulum;
use App\Enums\JenisKelamin;
use App\Enums\Jenjang;
use App\Enums\KelompokMapel;
use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Enums\TipeRombel;
use App\Models\EkskulAnggota;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\Santri;
use App\Models\SilabusButir;
use App\Models\Unit;
use App\Models\Wali;
use App\Queries\Akademik\DataRapor;
use App\Queries\Kurikulum\PetaSilabus;
use App\Support\Dokumen\FotoSantriPdf;
use App\Support\Dokumen\KopLembaga;
use App\Support\Telepon;
use Illuminate\Support\Str;

/**
 * Data Rapor Umum Kurikulum Merdeka (SMP/SMA/SMK, Tahap 12D-1): identitas sekolah (12 butir) & peserta didik
 * (17 butir + foto), nilai akhir per kelompok mapel + capaian kompetensi, kokurikuler, ekstrakurikuler, PKL (SMK),
 * ketidakhadiran, catatan wali kelas. Nilai dari DataRapor (beku di rapor.data bila sudah final).
 */
final class DataRaporFormal
{
    /** Urutan & label kelompok mapel rapor formal. */
    public const KELOMPOK = [
        KelompokMapel::Umum->value => 'Kelompok Mata Pelajaran Umum',
        KelompokMapel::Kejuruan->value => 'Kelompok Mata Pelajaran Kejuruan',
        KelompokMapel::Diniyah->value => 'Kelompok Mata Pelajaran Keagamaan',
        KelompokMapel::MuatanLokal->value => 'Muatan Lokal',
    ];

    public const JENJANG = [
        'smp' => ['SEKOLAH MENENGAH PERTAMA', 'SMP'],
        'mts' => ['MADRASAH TSANAWIYAH', 'MTs'],
        'sma' => ['SEKOLAH MENENGAH ATAS', 'SMA'],
        'ma' => ['MADRASAH ALIYAH', 'MA'],
        'smk' => ['SEKOLAH MENENGAH KEJURUAN', 'SMK'],
    ];

    private const EKSKUL = ['A' => 'Sangat Baik', 'B' => 'Baik', 'C' => 'Cukup', 'D' => 'Perlu Bimbingan'];

    public function __construct(
        private readonly DataRapor $data,
        private readonly PetaSilabus $silabus,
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
        $ekskul = EkskulAnggota::query()->withoutGlobalScopes()->with('ekskul')->whereIn('santri_id', $ids === [] ? [0] : $ids)
            ->where('tahun_ajaran_id', $ta->id)->whereNull('keluar_pada')->get()->groupBy('santri_id');
        $unit = Unit::query()->withoutGlobalScopes()->with('kepala')->findOrFail($kelas->unit_id);
        $sekolah = $this->sekolah($unit);
        $smk = $unit->jenjang === Jenjang::Smk;
        $kepala = Pegawai::query()->withoutGlobalScopes()->where('user_id', $unit->kepala_user_id)->first();
        $wali = Pegawai::query()->withoutGlobalScopes()->with('user')->find($kelas->wali_kelas_id);
        $tanggal = trim(($sekolah['kabupaten'] ?: '').', '.($pengaturan->tanggal_rapor ?? now())->translatedFormat('j F Y'), ', ');
        $materi = $this->materi($kelas, $semester, $ta->nama);
        // Rombel formal pertama santri di unit ini; anggota diurutkan mundur supaya yang paling awal menang.
        $diterima = KelasSantri::query()->join('kelas as k', 'k.id', '=', 'kelas_santri.kelas_id')->whereIn('kelas_santri.santri_id', $ids === [] ? [0] : $ids)
            ->where('k.unit_id', $unit->id)->where('k.tipe_rombel', TipeRombel::Formal->value)
            ->orderByDesc('kelas_santri.mulai')->orderByDesc('kelas_santri.id')->pluck('k.nama', 'kelas_santri.santri_id')->all();
        $hasil = [];

        foreach ($rekap['santri'] as $s) {
            if (! in_array($s['santri_id'], $ids, true)) {
                continue;
            }

            /** @var Rapor|null $r */
            $r = $tersimpan->get($s['santri_id']);
            $beku = $r !== null && $r->status !== StatusRapor::Draft && is_array($r->data) && $r->data !== [];
            $d = $beku ? $r->data : $this->data->snapshot($rekap, $s['santri_id']);
            $smt = $semester === Semester::Ganjil ? 'nilai_ganjil' : 'nilai_genap';

            $hasil[] = [
                'santri_id' => $s['santri_id'],
                'rapor_id' => $r?->id,
                'nomor' => $r?->nomor,
                'draf' => ! $beku,
                'final' => $beku,
                'smk' => $smk,
                'jenjang' => self::JENJANG[$unit->jenjang->value] ?? [mb_strtoupper($unit->jenjang->getLabel()), $unit->jenjang->getLabel()],
                'sekolah' => $sekolah,
                'peserta' => $this->peserta($profil->get($s['santri_id']), $s, $diterima[$s['santri_id']] ?? null),
                'kelas' => [
                    'nama' => $kelas->nama, 'tingkat' => $kelas->tingkat, 'fase' => $kelas->fase,
                    'program' => $kelas->program_keahlian, 'konsentrasi' => $kelas->konsentrasi_keahlian,
                ],
                'tahun_ajaran' => $ta->nama,
                'semester' => $semester->value,
                'grup' => self::grup($d['mapel'] ?? [], (array) ($r->capaian ?? []), $materi),
                'rata' => $d['rata'] ?? null,
                'kokurikuler' => $r->kokurikuler ?? [],
                'ekskul' => $ekskul->get($s['santri_id'], collect())->map(fn (EkskulAnggota $a): array => [
                    'nama' => $a->ekskul->nama ?? '–',
                    'predikat' => self::EKSKUL[$a->{$smt}] ?? '–',
                    'keterangan' => $a->deskripsi,
                ])->values()->all(),
                'pkl' => $smk ? ($r->pkl ?? []) : [],
                'kehadiran' => $d['kehadiran'] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0],
                'catatan' => $r?->catatan_wali_kelas,
                'wali_kelas' => ['nama' => $wali?->user?->name, 'nip' => $wali?->niy],
                'kepala' => ['nama' => $unit->kepala?->name, 'nip' => $kepala?->niy],
                'tanggal' => $tanggal,
            ];
        }

        return $hasil;
    }

    /**
     * Mapel dikelompokkan sesuai Kurikulum Merdeka (A. Umum, B. Kejuruan, …), nomor ulang per kelompok.
     * Capaian = isian wali kelas (rapor.capaian[mapel_id]) → deskripsi nilai → kalimat dari materi silabus → kalimat umum.
     *
     * @param  list<array<string, mixed>>  $mapel
     * @param  array<int|string, mixed>  $capaian
     * @param  array<int, list<string>>  $materi  materi pokok silabus per mapel_id
     * @return list<array{label: string, mapel: list<array<string, mixed>>}>
     */
    private static function grup(array $mapel, array $capaian, array $materi): array
    {
        $hasil = [];
        $huruf = 'A';

        foreach (self::KELOMPOK as $kode => $label) {
            $isi = array_values(array_filter($mapel, fn (array $m): bool => ($m['kelompok'] ?? KelompokMapel::Umum->value) === $kode));

            if ($isi === []) {
                continue;
            }

            $hasil[] = [
                'label' => $huruf++.'. '.$label,
                'mapel' => array_map(fn (array $m, int $i): array => [
                    'no' => $i + 1,
                    'nama' => $m['nama'],
                    'kkm' => $m['kkm'],
                    'nilai' => $m['nilai'],
                    'teks' => $m['nilai'] === null ? '–' : (string) (int) round($m['nilai']), // rapor Kurikulum Merdeka: bilangan bulat
                    'merah' => $m['nilai'] !== null && $m['nilai'] < $m['kkm'],
                    'capaian' => self::capaian($m, $capaian[$m['mapel_id'] ?? 0] ?? null, $materi[$m['mapel_id'] ?? 0] ?? []),
                ], $isi, array_keys($isi)),
            ];
        }

        return $hasil;
    }

    /**
     * Materi pokok silabus (Tahap 12B) tiap mapel rombel pada semester ini.
     *
     * @return array<int, list<string>>
     */
    private function materi(Kelas $kelas, Semester $semester, string $ta): array
    {
        $ids = MapelKelas::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->pluck('mapel_id')->map(fn (mixed $id): int => (int) $id)->values()->all();
        $peta = $this->silabus->muat($ta, $ids);
        $hasil = [];

        foreach ($ids as $id) {
            $hasil[$id] = $peta->untuk($id, $ta, JalurKurikulum::dariKelas($kelas), $kelas->tingkat, $semester)['butir']
                ->map(fn (SilabusButir $b): string => Str::limit(trim((string) $b->materi, " .;\n"), 80, '…'))->filter()->unique()->values()->all();
        }

        return $hasil;
    }

    /**
     * Belum ada nilai per materi, jadi kalimat silabus hanya konsep awal: materi pertama = yang dikuasai, materi terakhir =
     * yang perlu dikuatkan. Wali kelas menggantinya lewat isian capaian (D-175).
     *
     * @param  array<string, mixed>  $m
     * @param  list<string>  $materi
     */
    private static function capaian(array $m, mixed $isian, array $materi): string
    {
        if (is_string($isian) && trim($isian) !== '') {
            return trim($isian);
        }

        if (filled($m['deskripsi'] ?? null)) {
            return (string) $m['deskripsi'];
        }

        if ($m['nilai'] === null) {
            return '–';
        }

        $tuntas = $m['nilai'] >= $m['kkm'];
        // Dibulatkan seperti yang tercetak: 79,5 tampil 80, jadi kalimatnya juga mengikuti 80.
        $mutu = match (true) {
            round($m['nilai']) >= 90 => 'sangat baik',
            round($m['nilai']) >= 80 => 'baik',
            default => 'cukup baik',
        };

        if (count($materi) < 2) {
            return $tuntas
                ? "Menunjukkan penguasaan yang {$mutu} pada mata pelajaran {$m['nama']}."
                : "Perlu peningkatan dan bimbingan pada mata pelajaran {$m['nama']}.";
        }

        // Huruf awal dikecilkan di tengah kalimat, kecuali singkatan (HTML, NKRI).
        [$kuat, $lemah] = array_map(fn (string $t): string => preg_match('/^\p{Lu}\p{Ll}/u', $t) === 1 ? Str::lcfirst($t) : $t, [$materi[0], $materi[count($materi) - 1]]);

        return $tuntas
            ? "Menunjukkan penguasaan yang {$mutu} pada materi {$kuat}; perlu penguatan pada materi {$lemah}."
            : "Perlu peningkatan pada materi {$lemah}; mulai memahami materi {$kuat}.";
    }

    /** @return array<string, string|null> 12 butir Identitas Sekolah. */
    private function sekolah(Unit $unit): array
    {
        $i = $unit->identitas ?? [];
        $kop = KopLembaga::untuk($unit);

        return [
            'nama' => $unit->nama, 'npsn' => $unit->npsn, 'nss' => $i['nss'] ?? null,
            'alamat' => $unit->alamat ?: ((string) pengaturan('pondok.alamat', '') ?: null), 'alamat_lengkap' => $kop['alamat'], 'kontak' => $kop['kontak'],
            'yayasan' => $kop['yayasan'],
            'kode_pos' => $i['kode_pos'] ?? null, 'telepon' => Telepon::tampil($i['telepon'] ?? null), 'desa' => $i['desa'] ?? null,
            'kecamatan' => $i['kecamatan'] ?? null, 'kabupaten' => $i['kabupaten'] ?? null, 'provinsi' => $i['provinsi'] ?? null,
            'website' => $i['website'] ?? null, 'email' => $i['email'] ?? null,
        ];
    }

    /**
     * 17 butir Identitas Peserta Didik. NIK tidak pernah dicetak.
     *
     * @param  array<string, mixed>  $baris
     * @return array<string, mixed>
     */
    private function peserta(?Santri $s, array $baris, ?string $diterima): array
    {
        $wali = $s->wali ?? collect();
        $cari = fn (HubunganWali $h): ?Wali => $wali->first(fn (Wali $w): bool => ($w->pivot->hubungan ?? null) === $h->value || $w->hubungan === $h);
        [$ayah, $ibu, $waliPd] = [$cari(HubunganWali::Ayah), $cari(HubunganWali::Ibu), $cari(HubunganWali::Wali)];
        $ortu = $ayah ?? $ibu;

        return [
            'nama' => $baris['nama'],
            'nisn' => $baris['nisn'],
            'nis' => $baris['nis'],
            'ttl' => trim(($s->tempat_lahir ?? '').', '.($s?->tanggal_lahir?->translatedFormat('j F Y') ?? ''), ', '),
            'jk' => $s?->jk === JenisKelamin::P ? 'Perempuan' : ($s?->jk === JenisKelamin::L ? 'Laki-laki' : null),
            'agama' => $s?->agama,
            'status_keluarga' => $s?->status_keluarga,
            'anak_ke' => $s?->anak_ke,
            'alamat' => $s === null ? null : (KopLembaga::alamat($s->alamat, $s->only(['desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_pos'])) ?: null),
            'telepon' => Telepon::tampil($ortu?->phone),
            'sekolah_asal' => $s?->asal_sekolah,
            'diterima_kelas' => $diterima,
            'diterima_tanggal' => $s?->tanggal_masuk?->translatedFormat('j F Y'),
            'ayah' => $ayah?->nama,
            'ibu' => $ibu?->nama,
            'alamat_ortu' => $ortu->alamat ?? null,
            'telepon_ortu' => Telepon::tampil($ortu?->phone),
            'kerja_ayah' => $ayah?->pekerjaan,
            'kerja_ibu' => $ibu?->pekerjaan,
            'wali' => $waliPd?->nama,
            'alamat_wali' => $waliPd?->alamat,
            'telepon_wali' => Telepon::tampil($waliPd?->phone),
            'kerja_wali' => $waliPd?->pekerjaan,
            'foto' => $s === null ? null : FotoSantriPdf::dataUri($s),
        ];
    }
}
