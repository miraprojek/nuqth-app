<?php

namespace App\Http\Controllers;

use App\Actions\Dokumen\CatatCetakDokumen;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\StatusSantri;
use App\Models\IzinSantri;
use App\Models\Kelas;
use App\Models\MutasiSantri;
use App\Models\Santri;
use App\Models\User;
use App\Support\Dokumen\DokumenSantri;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unduh PDF dokumen santri (SPEC §6.1). Setiap cetak dicatat lewat Action CatatCetakDokumen (R1).
 * Rute berada di dalam panel admin sehingga autentikasi, 2FA, dan cakupan unit/kelas berlaku.
 */
class CetakDokumen extends Controller
{
    public function __construct(
        private readonly ActionRunner $runner,
        private readonly DokumenSantri $dokumen,
    ) {}

    /** ?santri=1,2,3 atau ?kelas=ID (seluruh santri aktif di kelas); ?lembar=a4 untuk lembar 3 × 3 bolak-balik. */
    public function kartu(Request $request): Response
    {
        $kelasId = $request->integer('kelas') ?: null;

        if ($kelasId !== null) {
            $kelas = Kelas::query()->findOrFail($kelasId);
            $santri = Santri::query()->anggotaRombel($kelas->id)->where('status', StatusSantri::Aktif->value)->orderBy('nama')->get();
            $nama = 'kartu-'.Str::slug(istilah('santri')).'-'.Str::slug($kelas->nama).'.pdf';
        } else {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->query('santri', '')))));
            abort_if($ids === [] || count($ids) > CatatCetakDokumen::MAKS_SANTRI, 422, 'Pilih santri yang akan dicetak.');
            $santri = Santri::query()->whereKey($ids)->orderBy('nama')->get();
            abort_if($santri->count() !== count(array_unique($ids)), 404);
            $nama = $santri->count() === 1 ? 'kartu-'.$santri->first()?->nis.'.pdf' : 'kartu-'.Str::slug(istilah('santri')).'.pdf';
        }

        abort_if($santri->isEmpty(), 404, 'Tidak ada santri aktif di kelas ini.');

        $this->catat($request, ['jenis' => CatatCetakDokumen::KARTU, 'santri_ids' => $santri->modelKeys()]);

        $a4 = $request->query('lembar') === 'a4';

        return $this->pdf($this->dokumen->kartu($santri, $a4), $a4 ? str_replace('.pdf', '-a4.pdf', $nama) : $nama);
    }

    public function bukuInduk(Request $request, Santri $santri): Response
    {
        $this->catat($request, ['jenis' => CatatCetakDokumen::BUKU_INDUK, 'santri_ids' => [$santri->id]]);

        return $this->pdf($this->dokumen->bukuInduk($santri), 'buku-induk-'.$santri->nis.'.pdf');
    }

    public function suratMutasi(Request $request, MutasiSantri $mutasi): Response
    {
        $this->catat($request, ['jenis' => CatatCetakDokumen::SURAT_MUTASI, 'mutasi_id' => $mutasi->id]);

        return $this->pdf($this->dokumen->suratMutasi($mutasi), 'surat-mutasi-'.Str::slug($mutasi->nomor_surat).'.pdf');
    }

    public function suratIzin(Request $request, IzinSantri $izin): Response
    {
        $this->catat($request, ['jenis' => CatatCetakDokumen::SURAT_IZIN, 'izin_id' => $izin->id]);

        return $this->pdf($this->dokumen->suratIzin($izin), 'surat-izin-'.Str::slug((string) $izin->nomor).'.pdf');
    }

    /** @param array<string, mixed> $input */
    private function catat(Request $request, array $input): void
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $hasil = $this->runner->run(app(CatatCetakDokumen::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), $input);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak mencetak dokumen ini.');
        } catch (ValidationException $e) {
            abort(422, implode(' ', $e->validator->errors()->all()));
        }

        abort_unless($hasil->isOk(), 403, (string) $hasil->message);
    }

    private function pdf(string $isi, string $nama): Response
    {
        return response($isi, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nama.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
