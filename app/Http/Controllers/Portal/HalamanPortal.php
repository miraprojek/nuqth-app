<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Akademik\Rapor\CatatUnduhAkademik;
use App\Actions\Analitik\CetakProfilPerkembangan;
use App\Actions\Ijazah\CatatUnduhIjazah;
use App\Actions\Kepribadian\CatatUnduhKepribadian;
use App\Actions\Komunikasi\Bantuan\AjukanTiket;
use App\Actions\Portal\KonfirmasiTransferWali;
use App\Actions\Rapor\CetakDokumenRapor;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\JenisIjazah;
use App\Enums\KegiatanAlumni;
use App\Enums\RespondenPotensi;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusProfilPotensi;
use App\Enums\StatusRapor;
use App\Enums\TipeRombel;
use App\Http\Controllers\Controller;
use App\Http\Controllers\UnduhIjazah;
use App\Models\AlumniBerkas;
use App\Models\AlumniInfo;
use App\Models\Ijazah;
use App\Models\IjazahClearance;
use App\Models\IjazahPengajuan;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\LaporanKepribadian;
use App\Models\PotensiProfil;
use App\Models\Rapor;
use App\Models\Transkrip;
use App\Queries\Akademik\JadwalGabungan;
use App\Queries\Alumni\BrankasBerkas;
use App\Queries\Cbt\UjianSantri;
use App\Queries\Ijazah\PeriksaClearance;
use App\Queries\Portal\BelanjaSantri;
use App\Queries\Portal\DataPortal;
use App\Queries\Potensi\AngketSaya;
use App\Support\Akademik\AnggotaRombel;
use App\Support\Dokumen\DokumenAkademik;
use App\Support\Dokumen\DokumenKelulusan;
use App\Support\Dokumen\DokumenKepribadian;
use App\Support\Dokumen\DokumenRapor;
use App\Support\FeatureFlags;
use App\Support\Portal\KonteksPortal;
use App\Support\Portal\MenuPortal;
use App\Support\Potensi\PersetujuanPotensi;
use App\Support\Tur\RegistriTur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman baca Portal Santri & Wali (SPEC §11). Santri yang ditampilkan SELALU dari KonteksPortal
 * (milik pengguna; `?anak=` divalidasi middleware). Penulisan lewat AksiPortal → Action.
 */
final class HalamanPortal extends Controller
{
    /** Halaman yang tetap berisi untuk alumni tanpa data santri; halaman lain membutuhkan santri. */
    private const TANPA_SANTRI = ['portal.alumni', 'portal.berkas', 'portal.ijazah', 'portal.tracer', 'portal.profil', 'portal.pesan'];

    public function __construct(private readonly DataPortal $data, private readonly BrankasBerkas $brankas) {}

    public function beranda(): View
    {
        $k = $this->konteks();
        $s = $k->santri();

        if ($k->isAlumni()) {
            return $this->tampil('portal.alumni', 'portal', [
                'alumni' => $k->alumni()?->loadCount('riwayat')->load('unit'),
                'ijazah' => $this->brankas->ijazah($s, $k->alumni())->with(['unit', 'verifikasi'])->get(),
                'pengumuman' => $this->data->pengumuman($k->user, $s, 3),
                'info' => AlumniInfo::query()->where('terbit', true)->where(fn ($q) => $q->whereNull('batas_waktu')->orWhere('batas_waktu', '>=', today()))->latest('id')->limit(5)->get(),
                'tawaranTur' => RegistriTur::perluDitawarkan($k->user, 'portal'),
            ]);
        }

        return $this->tampil('portal.beranda', 'portal', [
            'ringkas' => $s === null ? null : $this->data->ringkasan($s),
            'pengumuman' => $this->data->pengumuman($k->user, $s, 3),
            // Hanya akun santri sendiri yang boleh mengerjakan; wali tidak melihat pintu masuk ujian.
            'ujian' => $s === null || $k->isWali() ? [] : app(UjianSantri::class)->milik($s->id),
            'akses' => MenuPortal::aksesCepat($k),
            'tawaranTur' => RegistriTur::perluDitawarkan($k->user, 'portal'),
        ]);
    }

    public function kehadiran(): View
    {
        $s = $this->konteks()->santri();

        return $this->tampil('portal.kehadiran', 'portal.kehadiran', $s === null ? [] : $this->data->kehadiran($s));
    }

    public function hafalan(): View
    {
        $s = $this->konteks()->santri();

        return $this->tampil('portal.hafalan', 'portal.hafalan', ['hafalan' => $s === null ? null : $this->data->hafalan($s)]);
    }

    public function nilai(): View
    {
        $s = $this->konteks()->santri();

        return $this->tampil('portal.nilai', 'portal.nilai', $s === null ? ['mapel' => [], 'rapor' => collect()] : $this->data->nilai($s));
    }

    public function rapor(Rapor $rapor, DokumenAkademik $dokumen): Response
    {
        $s = $this->konteks()->santri();
        abort_unless($s !== null && $rapor->santri_id === $s->id && $rapor->status === StatusRapor::Terbit, 404);

        if ($rapor->pdf_path !== null && Storage::disk('local')->exists($rapor->pdf_path)) {
            $isi = (string) Storage::disk('local')->get($rapor->pdf_path);
        } else {
            $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($rapor->kelas_id);
            $isi = $dokumen->raporKelas($kelas, $rapor->semester, [$s->id]);
        }

        return response($isi, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="rapor-'.Str::slug($s->nama).'-s'.$rapor->semester->value.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Dokumen ber-QR Tahap 12D-1: rapor (buku), asts, khs (pondok), profil. Milik santri lain → 403; belum terbit → 404. */
    public function dokumen(string $jenis, int $id, ActionRunner $runner, DokumenRapor $pdf, DokumenKelulusan $kelulusan): Response
    {
        if (in_array($jenis, ['transkrip', 'ijazah', 'ijazah-umum'], true)) {
            return $this->dokumenKelulusan($jenis, $id, $runner, $kelulusan);
        }

        if ($jenis === 'laporan-kepribadian') {
            return $this->laporanKepribadian($id, $runner);
        }

        $s = $this->konteks()->santri();
        // Tanpa global scope unit (akun portal bukan staf unit); kepemilikan dicek di baris berikut.
        $rapor = Rapor::query()->withoutGlobalScopes()->findOrFail($id);
        abort_unless($s !== null && $rapor->santri_id === $s->id, 403);
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($rapor->kelas_id);
        $pondok = $kelas->tipe_rombel === TipeRombel::PondokTmi;
        $bagian = match ($jenis) {
            'rapor' => $pondok ? CetakDokumenRapor::BUKU : CetakDokumenRapor::BAGIAN_FORMAL,
            'asts', 'khs' => $pondok ? [$jenis] : null,
            'profil' => [],
            default => null,
        };
        $terbit = $rapor->status === StatusRapor::Terbit || ($jenis === 'asts' && $rapor->asts_diterbitkan_pada !== null);
        abort_if($bagian === null || ! $terbit, 404);

        // Kepemilikan sudah dicek di atas; dokumen dibuat atas nama sistem (izin cetak staf tidak diberikan ke portal) dan tetap diaudit.
        $input = ['kelas_id' => $kelas->id, 'semester' => $rapor->semester->value, 'santri_ids' => [$s->id]];
        $hasil = $jenis === 'profil'
            ? $runner->run(app(CetakProfilPerkembangan::class), Actor::system(), $input)
            : $runner->run(app(CetakDokumenRapor::class), Actor::system(), [...$input, 'bagian' => $bagian]);
        abort_unless($hasil->isOk(), 404);
        $isi = match (true) {
            $jenis === 'profil' => $pdf->profil($hasil->data),
            $hasil->data['versi'] === 'pondok' => $pdf->pondok($hasil->data['buku'], $hasil->data['bagian']),
            default => $pdf->formal($hasil->data['buku'], $hasil->data['bagian']),
        };

        return response($isi, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$jenis.'-'.Str::slug($s->nama).'-s'.$rapor->semester->value.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function berkas(): View
    {
        $k = $this->konteks();

        return $this->tampil('portal.berkas', 'portal.berkas', [
            'brankas' => $this->brankas->untuk($k->santri(), $k->isWali() ? null : $k->alumni()),
            // Wali yang dulu santri pondok ini: berkasnya sendiri dipisah dari berkas ananda.
            'milikSaya' => $k->isWali() && $k->alumni() !== null ? $this->brankas->untuk(null, $k->alumni()) : [],
        ]);
    }

    public function unduhBerkas(int $berkas, ActionRunner $runner): Response
    {
        $k = $this->konteks();
        $b = AlumniBerkas::query()->findOrFail($berkas);
        abort_unless(($b->santri_id !== null && $b->santri_id === $k->santri()?->id) || ($b->alumni_id !== null && $b->alumni_id === $k->alumni()?->id), 403);
        // Scan ijazah umum hanya keluar lewat arsipnya, setelah diverifikasi TU.
        abort_unless($this->brankas->berkas($k->santri(), $k->alumni())->whereKey($b->id)->exists(), 404);
        $runner->run(app(CatatUnduhIjazah::class), Actor::system(), ['jenis' => 'berkas', 'id' => $b->id]);

        return UnduhIjazah::kirimBerkas($b);
    }

    /** Laporan Kepribadian terbit (Tahap 12E-3): milik orang lain → 403; draf, ditarik, atau dicabut → 404. Isinya dari data beku. */
    private function laporanKepribadian(int $id, ActionRunner $runner): Response
    {
        $l = LaporanKepribadian::query()->withoutGlobalScope('unit')->findOrFail($id);
        abort_unless($l->santri_id === $this->konteks()->santri()?->id, 403);
        abort_unless(LaporanKepribadian::untukPortal($l->santri_id)->whereKey($l->id)->exists(), 404);
        $runner->run(app(CatatUnduhKepribadian::class), Actor::system(), ['jenis' => 'laporan', 'id' => $l->id]);

        return UnduhIjazah::kirim(app(DokumenKepribadian::class)->laporan($l), 'application/pdf', 'laporan-kepribadian-'.$l->id.'.pdf');
    }

    public function kepribadian(): View
    {
        $s = $this->konteks()->santri();

        return $this->tampil('portal.kepribadian', 'portal.kepribadian', ['laporan' => $s === null ? collect() : LaporanKepribadian::untukPortal($s->id)->get()]);
    }

    /** Transkrip, ijazah pondok, dan ijazah umum: milik orang lain → 403; belum terbit atau dicabut → 404. */
    private function dokumenKelulusan(string $jenis, int $id, ActionRunner $runner, DokumenKelulusan $pdf): Response
    {
        $k = $this->konteks();
        $d = $jenis === 'transkrip' ? Transkrip::query()->withoutGlobalScopes()->whereNull('deleted_at')->with('verifikasi')->findOrFail($id)
            : Ijazah::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('jenis', $jenis === 'ijazah' ? JenisIjazah::Pondok->value : JenisIjazah::Umum->value)->with(['verifikasi', 'berkas'])->findOrFail($id);
        abort_unless(($d->santri_id !== null && $d->santri_id === $k->santri()?->id) || ($d instanceof Ijazah && $d->alumni_id !== null && $d->alumni_id === $k->alumni()?->id), 403);
        abort_if($d->dokumen_verifikasi_id === null || $d->verifikasi->status === StatusDokumenVerifikasi::Dicabut, 404);

        if ($d instanceof Transkrip) {
            $runner->run(app(CatatUnduhAkademik::class), Actor::system(), ['jenis' => CatatUnduhAkademik::TRANSKRIP, 'transkrip_id' => $d->id]);

            return UnduhIjazah::kirim($pdf->transkrip($d), 'application/pdf', 'transkrip-'.$d->id.'.pdf');
        }

        $runner->run(app(CatatUnduhIjazah::class), Actor::system(), ['jenis' => 'ijazah', 'id' => $d->id]);

        if ($d->jenis === JenisIjazah::Pondok) {
            return UnduhIjazah::kirim($pdf->ijazah($d), 'application/pdf', 'ijazah-'.$d->id.'.pdf');
        }

        abort_if($d->berkas === null, 404);

        return UnduhIjazah::kirimBerkas($d->berkas);
    }

    public function ijazah(PeriksaClearance $periksa): View
    {
        $k = $this->konteks();
        $s = $k->santri();
        $p = $s === null ? null : IjazahPengajuan::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('santri_id', $s->id)->with(['santri', 'unit', 'clearance'])->latest('id')->first();
        $syarat = [];

        if ($p !== null && $p->status->berjalan()) {
            foreach ($periksa->untuk($p->santri, $p->unit, $p->data_arab) as $kode => $h) {
                $c = ($p->clearance->first(fn (IjazahClearance $c): bool => $c->syarat->value === $kode) ?? new IjazahClearance(['syarat' => $kode]))->fill($h);
                $syarat[] = ['label' => $c->syarat->getLabel(), 'lolos' => $c->lolos(), 'rincian' => $c->lolos() ? [] : array_slice($h['rincian'], 0, 3)];
            }
        }

        $ijazah = $this->brankas->ijazah($s, $k->isWali() ? null : $k->alumni())->with(['unit', 'verifikasi'])->get();

        return $this->tampil('portal.ijazah', 'portal.ijazah', [
            'pengajuan' => $p, 'syarat' => $syarat, 'ijazah' => $ijazah,
            'bolehAjukan' => $s !== null && ! ($p?->status->berjalan() ?? false) && $ijazah->where('jenis', JenisIjazah::Pondok)->isEmpty()
                && KelasSantri::query()->where('santri_id', $s->id)->where('tipe_rombel', TipeRombel::PondokTmi->value)->where('status', StatusKelasSantri::Lulus->value)->exists(),
        ]);
    }

    /** Angket yang menunggu diisi dan hasil yang dibuka lewat `tampil_hasil` (Tahap 12E-1). */
    public function potensi(): View
    {
        $k = $this->konteks();
        $s = $k->santri();

        return $this->tampil('portal.potensi', 'portal.potensi', [
            'sesi' => $s === null || $k->isAlumni() ? [] : AngketSaya::portal($s, $k->isWali() ? RespondenPotensi::WaliSantri : RespondenPotensi::Santri, $k->isWali() ? $k->user->id : null),
            'hasil' => $s === null ? collect() : AngketSaya::hasil($s->id, $k->isWali()),
            'izin' => $s === null || ! $k->isWali() ? null : PersetujuanPotensi::berlaku($s->id),
            'profil' => $s === null || ! $k->isWali() ? collect() : PotensiProfil::query()->withoutGlobalScope('unit')->with('tahunAjaran')->where('santri_id', $s->id)->where('status', StatusProfilPotensi::DisetujuiBk->value)->latest('disetujui_at')->get(),
        ]);
    }

    public function tracer(): View
    {
        $k = $this->konteks();
        $a = $k->alumni();
        abort_if($a === null && $k->santri() !== null, 404);

        return $this->tampil('portal.tracer', 'portal.tracer', ['riwayat' => $a?->riwayat()->get() ?? collect(), 'kegiatan' => KegiatanAlumni::cases()]);
    }

    public function tagihan(): View
    {
        $s = $this->konteks()->santri();

        return $this->tampil('portal.tagihan', 'portal.tagihan', [
            'keuangan' => $s === null ? null : $this->data->keuangan($s),
            'belanja' => $s === null || ! app(FeatureFlags::class)->enabled('koperasi') ? null : BelanjaSantri::untuk($s),
            'tujuan' => KonfirmasiTransferWali::TUJUAN,
        ]);
    }

    public function pesan(): View
    {
        $k = $this->konteks();

        return $this->tampil('portal.pesan', 'portal.pesan', [
            'pengumuman' => $this->data->pengumuman($k->user, $k->santri()),
            'tiket' => $this->data->tiket($k->user),
            'kategori' => AjukanTiket::KATEGORI,
        ]);
    }

    public function jadwal(Request $request): View
    {
        $s = $this->konteks()->santri();
        $jalur = JadwalGabungan::filter($request->query('jalur'));

        return $this->tampil('portal.jadwal', 'portal.jadwal', $s === null ? ['jadwal' => [], 'tugas' => collect(), 'duaRombel' => false, 'jalur' => $jalur, 'ujian' => ['tulis' => [], 'lisan' => []]] : $this->data->jadwal($s, $jalur));
    }

    public function profil(): View
    {
        $s = $this->konteks()->santri();

        return $this->tampil('portal.profil', 'portal.profil', ['santriDilihat' => $s, 'rombel' => $s === null ? [] : AnggotaRombel::perTipe($s)]);
    }

    /** Halaman luring PWA (tanpa data pribadi; di-cache service worker). */
    public function luring(): View
    {
        return view('portal.luring');
    }

    private function konteks(): KonteksPortal
    {
        return app(KonteksPortal::class);
    }

    /** @param  array<string, mixed>  $data */
    private function tampil(string $view, string $aktif, array $data = []): View
    {
        $k = $this->konteks();
        // Section `isi` dijalankan sebelum layout, jadi view anak dilewati bila datanya tidak ada.
        $kosong = $k->santri() === null && ($k->alumni() === null || ! in_array($view, self::TANPA_SANTRI, true));

        return view($kosong ? 'layouts.portal-akun' : $view, [...$data, 'belumTerhubung' => $kosong, 'konteks' => $k, 'santri' => $k->santri(), 'anak' => $k->anak(), 'menu' => MenuPortal::nav($k, $aktif), 'halaman' => $aktif]);
    }
}
