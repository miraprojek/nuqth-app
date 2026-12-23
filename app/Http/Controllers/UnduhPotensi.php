<?php

namespace App\Http\Controllers;

use App\Actions\Action;
use App\Actions\Potensi\Cetak\CatatUnduhPotensi;
use App\Actions\Potensi\Cetak\ProsesCetakPotensi;
use App\Actions\Potensi\Data\EksporDataPotensiSantri;
use App\Actions\Potensi\Iq\BukaIqEksternal;
use App\Actions\Potensi\Profil\BukaProfilPotensi;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\StatusCetak;
use App\Enums\StatusDokumenVerifikasi;
use App\Models\Kelas;
use App\Models\PotensiCetak;
use App\Models\PotensiGrouping;
use App\Models\PotensiHasil;
use App\Models\PotensiSesi;
use App\Models\User;
use App\Support\Dokumen\DokumenPotensi;
use App\Support\Potensi\EksporPotensi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Unduhan dokumen potensi untuk panel dan Portal: hak diperiksa dan dicatat `CatatUnduhPotensi`, respons tidak disimpan cache. */
final class UnduhPotensi extends Controller
{
    public function __construct(private readonly ActionRunner $runner, private readonly DokumenPotensi $dokumen) {}

    public function individu(Request $request, int $hasil): Response
    {
        return $this->laporan($request, 'individu', $hasil);
    }

    /** Santri/wali pemilik; akun lain dan sesi yang hasilnya belum dibuka mendapat 403. */
    public function portal(Request $request, int $hasil): Response
    {
        return $this->laporan($request, 'portal', $hasil);
    }

    public function kelas(Request $request, int $sesi, int $kelas, string $jenis): Response
    {
        $this->catat($request, ['jenis' => $jenis, 'sesi_id' => $sesi, 'kelas_id' => $kelas]);
        $s = PotensiSesi::query()->withoutGlobalScope('unit')->findOrFail($sesi);
        $k = Kelas::query()->withoutGlobalScopes()->findOrFail($kelas);
        $nama = $jenis.'-'.Str::slug($k->nama).'-sesi-'.$s->id;

        return match ($jenis) {
            'rekap-xlsx' => $this->berkas(EksporPotensi::rekap($s, [$k->id], 'xlsx'), $nama.'.xlsx'),
            'rekap-csv' => $this->berkas(EksporPotensi::rekap($s, [$k->id], 'csv'), $nama.'.csv'),
            'rekap' => UnduhIjazah::kirim($this->dokumen->rekap($s, new Collection([$k])), 'application/pdf', $nama.'.pdf'),
            'konsep' => UnduhIjazah::kirim($this->dokumen->konsep($s, $k), 'application/pdf', $nama.'.pdf'),
            'kartu' => UnduhIjazah::kirim($this->dokumen->kartu($s, $k), 'application/pdf', $nama.'.pdf'),
            default => UnduhIjazah::kirim($this->dokumen->angket($s), 'application/pdf', $nama.'.pdf'),
        };
    }

    public function massal(Request $request, int $cetak): Response
    {
        $this->catat($request, ['jenis' => 'massal', 'id' => $cetak]);
        $c = PotensiCetak::query()->withoutGlobalScope('unit')->findOrFail($cetak);
        $disk = Storage::disk(ProsesCetakPotensi::DISK);
        abort_unless($c->status === StatusCetak::Selesai && $c->path !== null && $disk->exists($c->path), 404);

        return UnduhIjazah::kirim((string) $disk->get($c->path), 'application/pdf', basename($c->path));
    }

    public function grouping(Request $request, int $grouping, string $format): Response
    {
        $this->catat($request, ['jenis' => 'grouping', 'id' => $grouping]);
        $g = PotensiGrouping::query()->withoutGlobalScope('unit')->findOrFail($grouping);

        return $this->berkas(EksporPotensi::kelompok($g, $format), 'kelompok-'.$g->id.'.'.$format);
    }

    /** Profil terpadu untuk staf dan wali; draf ditolak, dan angka IQ ikut tercetak hanya untuk pembaca yang berhak. */
    public function profil(Request $request, int $profil): Response
    {
        $d = $this->jalankan($request, BukaProfilPotensi::class, ['profil_id' => $profil, 'cetak' => true, 'iq' => true]);

        return UnduhIjazah::kirim($this->dokumen->profil($d['profil'], $d['isi'], $d['iq']), 'application/pdf', 'profil-potensi-'.Str::slug($d['profil']->santri->nama).'-'.$profil.'.pdf');
    }

    /** PDF asli psikolog, didekripsi saat diunduh (§B8). */
    public function iq(Request $request, int $iq): Response
    {
        return UnduhIjazah::kirim($this->jalankan($request, BukaIqEksternal::class, ['iq_id' => $iq, 'berkas' => true])['berkas'], 'application/pdf', "laporan-psikolog-{$iq}.pdf");
    }

    /** Salinan seluruh data potensi satu santri (ZIP). */
    public function data(Request $request, int $santri): Response
    {
        $d = $this->jalankan($request, EksporDataPotensiSantri::class, ['santri_id' => $santri]);

        return $this->berkas($d['path'], $d['nama']);
    }

    private function laporan(Request $request, string $jenis, int $id): Response
    {
        $this->catat($request, ['jenis' => $jenis, 'id' => $id]);
        $h = PotensiHasil::query()->withoutGlobalScope('unit')->with('verifikasi')->findOrFail($id);
        abort_if($h->dokumen_verifikasi_id === null || $h->verifikasi->status === StatusDokumenVerifikasi::Dicabut, 404);

        return UnduhIjazah::kirim($this->dokumen->laporan($h), 'application/pdf', 'laporan-'.Str::lower($h->jenis_analisis).'-'.Str::slug($h->santri->nama).'-'.$h->id.'.pdf');
    }

    private function berkas(string $path, string $nama): Response
    {
        return response()->download($path, $nama, ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
    }

    /** @param  array<string, mixed>  $input */
    private function catat(Request $request, array $input): void
    {
        $this->jalankan($request, CatatUnduhPotensi::class, $input);
    }

    /**
     * @param  class-string<Action>  $aksi
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function jalankan(Request $request, string $aksi, array $input): array
    {
        /** @var User $user */
        $user = $request->user();

        try {
            return $this->runner->run(app($aksi), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), $input)->data ?? [];
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak membuka dokumen ini.');
        } catch (ValidationException $e) {
            abort(422, $e->getMessage()); // mis. profil draf atau persetujuan sudah dicabut
        }
    }
}
