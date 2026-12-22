<?php

namespace Database\Seeders;

use App\Actions\Transkrip\SimpanNilaiUjianSekolah;
use App\Actions\Transkrip\TerbitkanTranskrip;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\HubunganWali;
use App\Enums\JenisKelamin;
use App\Enums\Jenjang;
use App\Enums\ProfilJam;
use App\Enums\ProgramTmi;
use App\Enums\Semester;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\Transkrip;
use App\Models\Unit;
use App\Models\Wali;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Data demo Tahap 12D-2: empat lulusan (Biasa 12 semester & Intensif 6 semester, putra dan putri, lengkap SMP/SMK dan nilai
 * ujian sekolah) dengan transkrip ber-QR. Idempoten: santri bernomor induk demo yang sudah ada tidak disentuh lagi.
 */
class Demo12d2Seeder extends Seeder
{
    private const LULUS = '2026-06-20';

    /** nis => [nama, nama Arab, putri, program, dasar nilai, ayah, ayah Arab, tempat lahir, tempat lahir Arab, tanggal lahir] */
    public const LULUSAN = [
        '26LLS001' => ['Ahmad Fauzan Hidayat', 'أحمد فوزان هداية', false, ProgramTmi::Biasa, 86, 'Zulkarnain Hidayat', 'ذو القرنين هداية', 'Bogor', 'بوغور', '2008-05-17'],
        '26LLS002' => ['Zahra Salsabila Rahman', 'زهراء سلسبيلا رحمن', true, ProgramTmi::Intensif, 91, 'Abdurrahman Hakim', 'عبد الرحمن حكيم', 'Ponorogo', 'بونوروغو', '2007-11-02'],
        '26LLS003' => ['Umar Maulana Shiddiq', 'عمر مولانا صديق', false, ProgramTmi::Intensif, 79, 'Hanif Shiddiq', 'حنيف صديق', 'Madiun', 'ماديون', '2007-08-23'],
        '26LLS004' => ['Najwa Fatimah Nasution', 'نجوى فاطمة ناسوتيون', true, ProgramTmi::Biasa, 83, 'Yusuf Nasution', 'يوسف ناسوتيون', 'Medan', 'ميدان', '2008-02-11'],
    ];

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;

        DB::transaction(function (): void {
            $this->lulusan();
            $this->transkrip();
        });
    }

    private function lulusan(): void
    {
        foreach (array_keys(self::LULUSAN) as $i => $nis) {
            if (Santri::query()->withoutGlobalScopes()->withTrashed()->where('nis', $nis)->exists()) {
                continue;
            }

            [$nama, $arab, $putri, $program, $dasar, $ayah, , $tempat, , $lahir] = self::LULUSAN[$nis];
            $tmi = $this->unit('TMI');
            $santri = Santri::query()->create([
                'unit_id' => $tmi->id, 'nis' => $nis, 'nisn' => '00'.(81234560 + $i), 'nama' => $nama, 'nama_arab' => $arab,
                'jk' => $putri ? JenisKelamin::P : JenisKelamin::L, 'tempat_lahir' => $tempat, 'tanggal_lahir' => $lahir, 'agama' => 'Islam',
                'status' => StatusSantri::Lulus, 'tanggal_masuk' => $program === ProgramTmi::Biasa ? '2020-07-13' : '2023-07-13',
                'alamat' => 'Jl. Pesantren No. 1', 'kabupaten' => 'Ponorogo', 'provinsi' => 'Jawa Timur',
            ]);
            $foto = "foto/santri/demo-{$santri->id}.jpg";
            Storage::disk('local')->put($foto, Demo12d1Seeder::gambarFoto($i, $putri));
            $santri->forceFill(['foto' => $foto])->save();
            $w = Wali::query()->create(['nama' => $ayah, 'hubungan' => HubunganWali::Ayah, 'pekerjaan' => 'Wiraswasta', 'alamat' => $santri->alamat]);
            $santri->wali()->attach($w->id, ['hubungan' => HubunganWali::Ayah->value, 'is_utama' => true, 'boleh_terima_notif' => false]);

            if ($program === ProgramTmi::Biasa) {
                $this->riwayat($santri, $tmi, $program, [2020 => 1, 2021 => 2, 2022 => 3, 2023 => 4, 2024 => 5, 2025 => 6], $dasar);
                $this->riwayat($santri, $this->unit('SMP'), null, [2020 => 7, 2021 => 8, 2022 => 9], $dasar - 2);
            } else {
                $this->riwayat($santri, $tmi, $program, [2023 => 1, 2024 => 3, 2025 => 6], $dasar);
            }

            $this->riwayat($santri, $this->unit('SMK'), null, [2023 => 10, 2024 => 11, 2025 => 12], $dasar - 1);
        }
    }

    /**
     * Riwayat rombel dan rapor terbit lampau sebagai baris beku (impor riwayat), satu tingkat per tahun ajaran.
     *
     * @param  array<int, int>  $tahun  tahun mulai → tingkat
     */
    private function riwayat(Santri $santri, Unit $unit, ?ProgramTmi $program, array $tahun, int $dasar): void
    {
        $mapel = Mapel::query()->withoutGlobalScopes()->with(['bidangStudi' => fn ($q) => $q->withoutGlobalScopes()])->where('unit_id', $unit->id)
            ->where('is_kokurikuler', false)->get()->sortBy(fn (Mapel $m): string => sprintf('%03d-%03d-%05d', $m->bidangStudi->urutan ?? 999, $m->urutan ?? 0, $m->id))->values();
        $akhir = array_key_last($tahun);
        $pondok = $program !== null;

        foreach ($tahun as $t => $tingkat) {
            $ta = TahunAjaran::query()->withoutGlobalScopes()->firstOrCreate(['unit_id' => $unit->id, 'nama' => $t.'/'.($t + 1)],
                ['mulai' => "{$t}-07-13", 'selesai' => ($t + 1).'-06-20', 'semester_aktif' => Semester::Genap, 'is_aktif' => false]);
            $smk = $unit->jenjang === Jenjang::Smk;
            $nama = $program === ProgramTmi::Intensif ? "{$tingkat} Int A" : $tingkat.'A';
            $kelas = Kelas::query()->withoutGlobalScopes()->firstOrCreate(['tahun_ajaran_id' => $ta->id, 'nama' => $nama], [
                'unit_id' => $unit->id, 'tingkat' => $tingkat, 'tipe_rombel' => $pondok ? TipeRombel::PondokTmi : TipeRombel::Formal, 'program' => $program,
                'profil_jam' => ProfilJam::Pagi, 'kapasitas' => 36, 'fase' => $pondok ? null : ($tingkat <= 9 ? 'D' : ($tingkat === 10 ? 'E' : 'F')),
                'program_keahlian' => $smk ? 'Teknik Jaringan Komputer dan Telekomunikasi' : null, 'konsentrasi_keahlian' => $smk ? 'Teknik Komputer dan Jaringan' : null,
            ]);
            KelasSantri::query()->create(['kelas_id' => $kelas->id, 'santri_id' => $santri->id, 'tahun_ajaran_id' => $ta->id, 'mulai' => "{$t}-07-13", 'selesai' => ($t + 1).'-06-20',
                'status' => $t === $akhir ? StatusKelasSantri::Lulus : StatusKelasSantri::Naik]);
            $urutan = $t - (int) array_key_first($tahun);

            foreach ([1, 2] as $smt) {
                $isi = [];

                foreach ($mapel as $m => $mp) {
                    // Sebagian mapel hanya diajarkan di tahun awal atau akhir, supaya kolom "–" ikut terlihat.
                    if (($m % 7 === 3 && $urutan === 0) || ($m % 9 === 5 && $t === $akhir)) {
                        continue;
                    }

                    $isi[] = [
                        'mapel_id' => $mp->id, 'nama' => $mp->nama, 'nama_arab' => $mp->nama_arab, 'nama_inggris' => null, 'kelompok' => $mp->kelompok->value,
                        'bidang' => $mp->bidangStudi?->only(['nama', 'nama_arab', 'nama_inggris']), 'kkm' => $mp->kkm,
                        'nilai' => (float) min(99, $dasar + ($m * 5 + $urutan * 2 + $smt + $santri->id) % 13 - 6),
                    ];
                }

                $rata = round(array_sum(array_column($isi, 'nilai')) / max(1, count($isi)), 2);
                Rapor::query()->withoutGlobalScopes()->create([
                    'santri_id' => $santri->id, 'kelas_id' => $kelas->id, 'unit_id' => $unit->id, 'tahun_ajaran_id' => $ta->id, 'semester' => $smt,
                    'template' => PengaturanRapor::untukUnit($unit->id)->template, 'status' => 'terbit', 'nomor' => "RIW-{$santri->id}-{$unit->kode}-{$t}-{$smt}",
                    'data' => ['santri' => ['nis' => $santri->nis, 'nisn' => $santri->nisn, 'nama' => $santri->nama], 'kelas' => ['nama' => $nama, 'tingkat' => $tingkat],
                        'tahun_ajaran' => $ta->nama, 'semester' => $smt, 'mapel' => $isi, 'rata' => $rata, 'kehadiran' => ['sakit' => 1, 'izin' => 0, 'alpa' => 0]],
                    'difinalkan_pada' => ($smt === 1 ? $t.'-12-15' : ($t + 1).'-06-10'), 'diterbitkan_pada' => ($smt === 1 ? $t.'-12-20' : ($t + 1).'-06-15'),
                ]);
            }
        }

        if (! $pondok) {
            $this->ujianSekolah($santri, $kelas, $mapel->all(), $dasar);
        }
    }

    /** @param list<Mapel> $mapel mapel ke-3 dst. sengaja ada yang tidak diujikan */
    private function ujianSekolah(Santri $santri, Kelas $kelas, array $mapel, int $dasar): void
    {
        foreach ($mapel as $i => $m) {
            if ($i % 3 === 2) {
                continue;
            }

            MapelKelas::query()->withoutGlobalScopes()->firstOrCreate(['kelas_id' => $kelas->id, 'mapel_id' => $m->id], ['jam_per_minggu' => 2]);
            $this->jalankan(SimpanNilaiUjianSekolah::class, ['kelas_id' => $kelas->id, 'mapel_id' => $m->id, 'nilai' => [['santri_id' => $santri->id, 'nilai' => min(98, $dasar + $i % 8 - 2)]]]);
        }
    }

    private function transkrip(): void
    {
        foreach (Santri::query()->withoutGlobalScopes()->whereIn('nis', array_keys(self::LULUSAN))->orderBy('nis')->get() as $s) {
            $biasa = self::LULUSAN[$s->nis][3] === ProgramTmi::Biasa;

            foreach (['TMI' => null, ...($biasa ? ['SMP' => '2023-06-10'] : []), 'SMK' => null] as $kode => $lulus) {
                $unit = $this->unit($kode);
                $jalur = $kode === 'TMI' ? TipeRombel::PondokTmi : TipeRombel::Formal;

                if (Transkrip::query()->withoutGlobalScopes()->where('santri_id', $s->id)->where('unit_id', $unit->id)->doesntExist()) {
                    $this->jalankan(TerbitkanTranskrip::class, ['santri_id' => $s->id, 'unit_id' => $unit->id, 'jalur' => $jalur->value, 'tanggal_lulus' => $lulus ?? self::LULUS]);
                }
            }
        }
    }

    private function unit(string $kode): Unit
    {
        return Unit::query()->withoutGlobalScopes()->where('kode', $kode)->firstOrFail();
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(string $action, array $input): ActionResult
    {
        $hasil = $this->runner->run(app($action), Actor::system(), $input);

        return $hasil->isOk() ? $hasil : throw new RuntimeException("Demo12d2Seeder: {$action} gagal — {$hasil->message}");
    }
}
