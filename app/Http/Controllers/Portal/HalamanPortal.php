<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Komunikasi\Bantuan\AjukanTiket;
use App\Actions\Portal\KonfirmasiTransferWali;
use App\Enums\StatusRapor;
use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\Rapor;
use App\Queries\Akademik\JadwalGabungan;
use App\Queries\Cbt\UjianSantri;
use App\Queries\Portal\DataPortal;
use App\Support\Akademik\AnggotaRombel;
use App\Support\Dokumen\DokumenAkademik;
use App\Support\Portal\KonteksPortal;
use App\Support\Portal\MenuPortal;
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
    public function __construct(private readonly DataPortal $data) {}

    public function beranda(): View
    {
        $k = $this->konteks();
        $s = $k->santri();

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

    public function tagihan(): View
    {
        $s = $this->konteks()->santri();

        return $this->tampil('portal.tagihan', 'portal.tagihan', [
            'keuangan' => $s === null ? null : $this->data->keuangan($s),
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

        return view($view, [...$data, 'konteks' => $k, 'santri' => $k->santri(), 'anak' => $k->anak(), 'menu' => MenuPortal::nav($k, $aktif), 'halaman' => $aktif]);
    }
}
