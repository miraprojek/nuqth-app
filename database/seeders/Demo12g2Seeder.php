<?php

namespace Database\Seeders;

use App\Actions\Surat\AjukanSurat;
use App\Actions\Surat\AturNomorAwal;
use App\Actions\Surat\BuatSpaMassal;
use App\Actions\Surat\CatatSuratMasuk;
use App\Actions\Surat\DisposisikanSurat;
use App\Actions\Surat\SahkanSurat;
use App\Actions\Surat\SimpanProfilSurat;
use App\Actions\Surat\SimpanSuratResmi;
use App\Actions\Surat\TindakLanjutDisposisi;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\JenisSurat;
use App\Models\Divisi;
use App\Models\MasaKhidmat;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\SuratKeluar;
use App\Models\Unit;
use App\Models\User;
use App\Support\Dokumen\MonogramPdf;
use App\Support\Surat\LogoSurat;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Data demo Tahap 12G-2: kop dan logo empat penerbit, SK pengurus 016 beserta SPA-nya, Surat Tugas SMP, Surat Keterangan SMK, dan dua surat masuk
 * dengan disposisi dua tingkat. Semua nama fiktif dan semua lewat ActionRunner. Idempoten: berhenti bila SK demonya sudah ada.
 */
class Demo12g2Seeder extends Seeder
{
    /** Kode unit (null = pondok) → [kode surat, inisial logo, subjudul, identitas izin, akun penandatangan, jabatan]. */
    private const PENERBIT = [
        [null, 'PPTDA', 'D N', 'Tarbiyatul Mu\'allimin wal Mu\'allimat', 'NSPP 510035020001', 'ustadz-15', 'Pimpinan Pondok'],
        ['TMI', 'TMI-DN', 'T M', null, null, 'ustadz', 'Direktur TMI'],
        ['SMP', 'SMP-DN', 'S P', null, 'NPSN 20512345 · Terakreditasi A', 'ustadz-19', 'Kepala Sekolah'],
        ['SMK', 'SMK-DN', 'S K', 'Teknik Komputer dan Jaringan', 'NPSN 20512346 · Terakreditasi B', 'ustadz-38', 'Kepala Sekolah'],
    ];

    private const ASAL = ['Ponorogo', 'Madiun', 'Magetan', 'Ngawi', 'Trenggalek', 'Kediri'];

    public function run(ActionRunner $runner): void
    {
        $akun = User::query()->with(['permissions', 'roles.permissions'])->whereIn('email', ['kesekretariatan@nuqth.test', 'mudir@nuqth.test'])->get()->keyBy('email');
        $masa = MasaKhidmat::query()->withoutGlobalScopes()->whereNull('unit_id')->where('nama', Demo12gSeeder::MASA)->first();
        $pegawai = Pegawai::query()->withoutGlobalScopes()->with('user')->where('is_aktif', true)->orderBy('id')->get()->keyBy(fn (Pegawai $p): string => str_replace('@nuqth.test', '', $p->user->email));

        if ($akun->count() < 2 || $masa === null || ! $pegawai->has('ustadz-38')
            || SuratKeluar::query()->withoutGlobalScopes()->where('jenis_surat', JenisSurat::SkPengurus->value)->where('masa_khidmat_id', $masa->id)->exists()) {
            return;
        }

        $sekretaris = Actor::fromUser($akun['kesekretariatan@nuqth.test']);
        $mudir = Actor::fromUser($akun['mudir@nuqth.test']);
        $jalankan = function (string $aksi, array $input, ?Actor $oleh = null) use ($runner, $sekretaris): ActionResult {
            $r = $runner->run(app($aksi), $oleh ?? $sekretaris, $input);

            return $r->isOk() ? $r : throw new RuntimeException("Data demo surat gagal: {$r->message}");
        };
        $sahkan = function (int $id) use ($jalankan, $mudir): void {
            $jalankan(AjukanSurat::class, ['surat_keluar_id' => $id]);
            $jalankan(SahkanSurat::class, ['surat_keluar_id' => $id], $mudir);
        };

        DB::transaction(function () use ($jalankan, $sahkan, $masa, $pegawai, $mudir): void {
            $unit = Unit::query()->withoutGlobalScopes()->whereIn('kode', ['TMI', 'SMP', 'SMK'])->get()->keyBy('kode');

            foreach (self::PENERBIT as [$kodeUnit, $kode, $inisial, $subjudul, $izin, $ttd, $jabatan]) {
                $u = $kodeUnit === null ? null : $unit[$kodeUnit];
                $berkas = LogoSurat::FOLDER.'/demo-'.strtolower($kode).'.png';
                Storage::disk('local')->put($berkas, (string) base64_decode(explode(',', MonogramPdf::dataUri($inisial), 2)[1]));
                $jalankan(SimpanProfilSurat::class, ['unit_id' => $u?->id, 'kode_surat_lembaga' => $kode, 'yayasan' => 'Yayasan Darul Nuqth', 'lembaga' => $u === null ? 'Pondok Pesantren Darul Nuqth' : $u->nama,
                    'subjudul' => $subjudul, 'identitas_izin' => $izin, 'alamat' => 'Jl. Pesantren No. 1, Ponorogo', 'telepon' => '0352 000111', 'surel' => 'info@darulnuqth.test', 'laman' => 'darulnuqth.test', 'kota' => 'Ponorogo',
                    'logo_path' => $berkas, 'penandatangan_pegawai_id' => $pegawai[$ttd]->id, 'penandatangan_jabatan' => $jabatan]);
                Storage::disk('local')->delete($berkas); // sudah disalin ke nama SHA-256
            }

            foreach ($pegawai->values() as $i => $p) {
                $p->forceFill(['asal_daerah' => $p->asal_daerah ?? self::ASAL[$i % count(self::ASAL)]])->save();
            }

            $jalankan(AturNomorAwal::class, ['jenis' => JenisSurat::SkPengurus->value, 'tahun' => 2026, 'terakhir' => 15]);
            $sk = (int) $jalankan(SimpanSuratResmi::class, ['jenis_surat' => JenisSurat::SkPengurus->value, 'masa_khidmat_id' => $masa->id, 'tanggal' => '2026-07-06', 'rincian' => ['tanggal_rapat' => '2026-06-30']])->data['id'];
            $sahkan($sk);
            $spa = $jalankan(BuatSpaMassal::class, ['surat_keluar_id' => $sk, 'tanggal' => '2026-07-06'])->data['ids'];
            array_map($sahkan, $spa);

            $sahkan((int) $jalankan(SimpanSuratResmi::class, ['jenis_surat' => JenisSurat::Tugas->value, 'unit_id' => $unit['SMP']->id, 'tanggal' => '2026-08-10', 'perihal' => 'Mendampingi peserta Lomba Pramuka Penggalang',
                'rincian' => ['pegawai_ids' => [$pegawai['ustadz-19']->id, $pegawai['ustadz-25']->id], 'mulai' => '2026-08-14', 'selesai' => '2026-08-16', 'tempat' => 'Bumi Perkemahan Ponorogo', 'dasar' => 'Undangan Kwartir Cabang tentang Lomba Pramuka Penggalang 2026']])->data['id']);
            $santri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('unit_id', $unit['SMK']->id)->where('status', 'aktif')->orderBy('id')->first();
            $sahkan((int) $jalankan(SimpanSuratResmi::class, ['jenis_surat' => JenisSurat::Keterangan->value, 'unit_id' => $unit['SMK']->id, 'tanggal' => '2026-08-11', 'perihal' => 'Surat Keterangan Aktif',
                ...($santri === null ? ['pegawai_id' => $pegawai['ustadz-37']->id] : ['santri_id' => $santri->id, 'isi' => '{nama_santri}, NIS {nis}, kelas {kelas}, adalah santri aktif di {lembaga} pada tahun pelajaran ini.']),
                'rincian' => ['keperluan' => 'Pengajuan beasiswa']])->data['id']);

            $pindaian = CatatSuratMasuk::FOLDER.'/demo-undangan.pdf';
            Storage::disk('local')->put($pindaian, Pdf::loadHTML('<h3>Contoh pindaian surat</h3><p>Undangan rapat koordinasi pondok pesantren. Berkas ini hanya data demo.</p>')->setPaper('a4')->output());
            $undangan = (int) $jalankan(CatatSuratMasuk::class, ['nomor_surat' => '045/FKPP/XII/2026', 'tanggal_surat' => today()->subDays(3)->toDateString(), 'tanggal_terima' => today()->subDays(2)->toDateString(), 'pengirim' => 'Forum Komunikasi Pondok Pesantren',
                'perihal' => 'Undangan rapat koordinasi', 'sifat' => 'penting', 'klasifikasi' => 'Undangan', 'berkas' => $pindaian])->data['id'];
            $bantuan = (int) $jalankan(CatatSuratMasuk::class, ['nomor_surat' => '12/DP/XII/2026', 'tanggal_surat' => today()->subDays(2)->toDateString(), 'tanggal_terima' => today()->subDay()->toDateString(), 'pengirim' => 'Dinas Pendidikan Kabupaten',
                'perihal' => 'Permintaan data sarana sekolah', 'sifat' => 'biasa', 'klasifikasi' => 'Permohonan'])->data['id'];

            // Dua tingkat: Pimpinan → divisi Kesekretariatan → stafnya. Surat kedua sudah selesai di tingkat bawah.
            $divisi = (int) Divisi::query()->withoutGlobalScopes()->whereNull('unit_id')->where('nama', 'Kesekretariatan')->value('id');

            foreach ([$undangan => 'Hadiri dan laporkan hasilnya.', $bantuan => 'Siapkan datanya bersama operator sekolah.'] as $surat => $instruksi) {
                $atas = $jalankan(DisposisikanSurat::class, ['surat_masuk_id' => $surat, 'divisi_id' => $divisi, 'instruksi' => $instruksi, 'batas_waktu' => today()->addDays(5)->toDateString()], $mudir)->data['disposisi_ids'][0];
                $bawah = $jalankan(DisposisikanSurat::class, ['surat_masuk_id' => $surat, 'induk_id' => $atas, 'kepada' => [$pegawai['ustadz-22']->user_id], 'instruksi' => 'Mohon dikerjakan dan kabari saya.', 'batas_waktu' => today()->addDays(4)->toDateString()],
                    Actor::fromUser(User::query()->findOrFail($pegawai['ustadz-21']->user_id)))->data['disposisi_ids'][0];

                if ($surat === $bantuan) {
                    $jalankan(TindakLanjutDisposisi::class, ['disposisi_id' => $bawah, 'catatan' => 'Data sarana SMP dan SMK sudah dikumpulkan.'], Actor::fromUser(User::query()->findOrFail($pegawai['ustadz-22']->user_id)));
                }
            }
        });
    }
}
