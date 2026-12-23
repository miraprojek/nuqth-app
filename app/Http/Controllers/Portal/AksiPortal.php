<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Action;
use App\Actions\Alumni\ArsipkanRiwayatTracer;
use App\Actions\Alumni\SimpanRiwayatTracer;
use App\Actions\Komunikasi\Bantuan\AjukanTiket;
use App\Actions\Koperasi\AturBatasWali;
use App\Actions\Koperasi\AturPinBelanja;
use App\Actions\Portal\AjukanIjazahPortal;
use App\Actions\Portal\AjukanIzinPulangWali;
use App\Actions\Portal\KonfirmasiTransferWali;
use App\Actions\Portal\PerbaruiProfilPortal;
use App\Actions\Potensi\Persetujuan\CabutPersetujuanPotensi;
use App\Actions\Potensi\Persetujuan\SimpanPersetujuanPotensi;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\CaraPersetujuanPotensi;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Portal\KonteksPortal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Aksi tulis Portal Santri & Wali: setiap permintaan → satu Action (Policy/izin → validasi → transaksi → audit).
 * `santri_id` selalu diambil dari KonteksPortal (bukan dari formulir) agar data keluarga lain tak tersentuh.
 */
final class AksiPortal extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function izin(Request $request): RedirectResponse
    {
        $s = $this->konteks()->santri();
        abort_if($s === null, 404);

        return $this->jalankan($request, app(AjukanIzinPulangWali::class), [
            ...$request->only(['jenis', 'keperluan', 'tujuan', 'penjemput', 'mulai', 'rencana_kembali']),
            'santri_id' => $s->id,
        ], route('portal.kehadiran').'#riwayat-izin');
    }

    public function transfer(Request $request): RedirectResponse
    {
        $s = $this->konteks()->santri();
        abort_if($s === null, 404);

        $request->validate(['berkas' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']], [], ['berkas' => 'foto/berkas bukti']);
        $berkas = $request->file('berkas');
        $path = $berkas->storeAs('bukti-transfer', Str::random(40).'.'.$berkas->extension(), 'local');

        try {
            $hasil = $this->eksekusi($request, app(KonfirmasiTransferWali::class), [
                ...$request->only(['tujuan', 'tanggal_transfer', 'bank_pengirim', 'nama_pengirim', 'catatan']),
                'jumlah_transfer' => (int) preg_replace('/\D+/', '', (string) $request->input('jumlah_transfer')),
                'santri_id' => $s->id,
                'berkas_path' => $path,
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete((string) $path);

            throw $e;
        }

        if (! $hasil->isOk()) {
            Storage::disk('local')->delete((string) $path);
        }

        return $this->tanggapi($request, $hasil, route('portal.tagihan').'#riwayat-transfer');
    }

    /** Persetujuan mandiri wali untuk asesmen potensi (UU PDP); hanya cakupan yang dicentang. */
    public function setujuiPotensi(Request $request): RedirectResponse
    {
        return $this->persetujuanPotensi($request, app(SimpanPersetujuanPotensi::class), ['cara' => CaraPersetujuanPotensi::Aplikasi->value]);
    }

    public function cabutPotensi(Request $request): RedirectResponse
    {
        return $this->persetujuanPotensi($request, app(CabutPersetujuanPotensi::class), $request->only('alasan'));
    }

    /** @param  array<string, mixed>  $input */
    private function persetujuanPotensi(Request $request, Action $action, array $input): RedirectResponse
    {
        $s = $this->konteks()->santri();
        abort_if($s === null, 404);

        return $this->jalankan($request, $action, [...$input, 'cakupan' => (array) $request->input('cakupan', []), 'santri_id' => $s->id], route('portal.potensi').'#persetujuan');
    }

    public function batasBelanja(Request $request): RedirectResponse
    {
        $s = $this->konteks()->santri();
        abort_if($s === null, 404);
        $angka = preg_replace('/\D+/', '', (string) $request->input('batas_wali'));

        return $this->jalankan($request, app(AturBatasWali::class), ['santri_id' => $s->id, 'batas_wali' => $angka === '' ? null : (int) $angka], route('portal.tagihan').'#belanja');
    }

    public function pinBelanja(Request $request): RedirectResponse
    {
        $s = $this->konteks()->santri();
        abort_if($s === null, 404);

        return $this->jalankan($request, app(AturPinBelanja::class), [...$request->only(['pin_baru', 'pin_baru_confirmation']), 'santri_id' => $s->id], route('portal.tagihan').'#belanja');
    }

    public function tiket(Request $request): RedirectResponse
    {
        $s = $this->konteks()->santri();

        return $this->jalankan($request, app(AjukanTiket::class), [
            ...$request->only(['kategori', 'judul', 'isi']),
            'unit_id' => $s?->unit_id,
        ], route('portal.pesan').'#tiket');
    }

    public function ijazah(Request $request): RedirectResponse
    {
        $s = $this->konteks()->santri();
        abort_if($s === null, 404);

        return $this->jalankan($request, app(AjukanIjazahPortal::class), ['santri_id' => $s->id, ...$request->only(['catatan'])], route('portal.ijazah'));
    }

    public function tracer(Request $request): RedirectResponse
    {
        $a = $this->konteks()->alumni();
        abort_if($a === null, 404);

        return $this->jalankan($request, app(SimpanRiwayatTracer::class), [
            ...array_filter($request->only(['riwayat_id', 'kegiatan', 'instansi', 'bidang', 'kota', 'mulai', 'selesai']), filled(...)), 'alumni_id' => $a->id,
        ], route('portal.tracer').'#riwayat');
    }

    public function arsipTracer(Request $request, int $riwayat): RedirectResponse
    {
        return $this->jalankan($request, app(ArsipkanRiwayatTracer::class), ['riwayat_id' => $riwayat], route('portal.tracer').'#riwayat');
    }

    public function profil(Request $request): RedirectResponse
    {
        return $this->jalankan($request, app(PerbaruiProfilPortal::class), array_filter(
            $request->only(['sandi_lama', 'email', 'phone', 'password', 'password_confirmation']),
            fn (mixed $v): bool => $v !== null && $v !== '',
        ), route('portal.profil'));
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(Request $request, Action $action, array $input, string $tujuan): RedirectResponse
    {
        return $this->tanggapi($request, $this->eksekusi($request, $action, $input), $tujuan);
    }

    /** @param  array<string, mixed>  $input */
    private function eksekusi(Request $request, Action $action, array $input): ActionResult
    {
        /** @var User $user */
        $user = $request->user();

        try {
            return $this->runner->run($action, Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), $input);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak melakukan aksi ini.');
        }
    }

    private function tanggapi(Request $request, ActionResult $hasil, string $tujuan): RedirectResponse
    {
        if (! $hasil->isOk()) {
            return redirect()->to($this->kembali($request))->withInput($request->except(['berkas', 'sandi_lama', 'password', 'password_confirmation', 'pin_baru', 'pin_baru_confirmation']))
                ->with('galat', (string) $hasil->message);
        }

        return redirect()->to($tujuan)->with('pesan', (string) $hasil->message);
    }

    private function konteks(): KonteksPortal
    {
        return app(KonteksPortal::class);
    }

    private function kembali(Request $request): string
    {
        $prev = url()->previous();

        return str_starts_with($prev, url('/portal')) ? $prev : route('portal');
    }
}
