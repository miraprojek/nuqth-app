<?php

namespace App\Http\Controllers;

use App\Actions\Action;
use App\Actions\Akademik\Rapor\CatatUnduhAkademik;
use App\Actions\Analitik\CetakLaporanAnalitik;
use App\Actions\Analitik\CetakProfilPerkembangan;
use App\Actions\Rapor\CetakDokumenRapor;
use App\Actions\Ujian\CatatCetakKartu;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\Semester;
use App\Enums\StatusCetak;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\RaporCetak;
use App\Models\RencanaAjar;
use App\Models\Skl;
use App\Models\Transkrip;
use App\Models\Ujian;
use App\Models\UjianEvent;
use App\Models\User;
use App\Support\Dokumen\DokumenAkademik;
use App\Support\Dokumen\DokumenCbt;
use App\Support\Dokumen\DokumenKelulusan;
use App\Support\Dokumen\DokumenRapor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unduh dokumen akademik (SPEC §6.3): rapor (hasil antrean/pratinjau), legger PDF/Excel, SKL,
 * kartu peserta ujian. Rute di panel admin (autentikasi + cakupan unit); setiap unduhan dicatat
 * lewat Action CatatUnduhAkademik (R1).
 */
class UnduhAkademik extends Controller
{
    public function __construct(
        private readonly ActionRunner $runner,
        private readonly DokumenAkademik $dokumen,
        private readonly DokumenRapor $rapor,
    ) {}

    /** Hasil cetak rapor 1 kelas dari antrean. */
    public function raporCetak(Request $request, RaporCetak $raporCetak): Response
    {
        abort_unless($raporCetak->status === StatusCetak::Selesai && $raporCetak->path !== null && Storage::disk('local')->exists($raporCetak->path), 404, 'Berkas rapor belum tersedia.');
        $this->catat($request, ['jenis' => CatatUnduhAkademik::RAPOR_CETAK, 'rapor_cetak_id' => $raporCetak->id]);

        return response(Storage::disk('local')->get($raporCetak->path), 200, $this->kepala(basename($raporCetak->path)));
    }

    /** Pratinjau rapor langsung (?santri=ID untuk satu santri). */
    public function rapor(Request $request, Kelas $kelas, int $semester): Response
    {
        $smt = Semester::tryFrom($semester) ?? abort(404);
        $santri = $request->integer('santri') ?: null;
        $this->catat($request, ['jenis' => CatatUnduhAkademik::RAPOR, 'kelas_id' => $kelas->id, 'semester' => $smt->value, 'santri_ids' => $santri === null ? null : [$santri]]);

        return response($this->dokumen->raporKelas($kelas, $smt, $santri === null ? null : [$santri]), 200,
            $this->kepala('rapor-'.Str::slug($kelas->nama).'-s'.$smt->value.($santri ? '-'.$santri : '').'.pdf'));
    }

    /** Laporan Analitik Hasil Belajar (QR ANL.): ?jalur=&unit=&ta=&semester=[&kelas=]. */
    public function analitik(Request $request): Response
    {
        $hasil = $this->jalankan($request, app(CetakLaporanAnalitik::class), [
            'jalur' => (string) $request->query('jalur'), 'unit_id' => $request->integer('unit'), 'tahun_ajaran_id' => $request->integer('ta'),
            'semester' => $request->integer('semester'), 'kelas_id' => $request->integer('kelas') ?: null,
        ]);

        return response($this->rapor->analitik($hasil->data), 200, $this->kepala('analitik-'.Str::slug($hasil->data['cakupan']).'-s'.$hasil->data['semester'].'.pdf'));
    }

    /** Profil Perkembangan (QR PRF.) satu santri (?santri=ID) atau seluruh rombel. */
    public function profil(Request $request, Kelas $kelas, int $semester): Response
    {
        $smt = Semester::tryFrom($semester) ?? abort(404);
        $santri = $request->integer('santri') ?: null;
        $hasil = $this->jalankan($request, app(CetakProfilPerkembangan::class), ['kelas_id' => $kelas->id, 'semester' => $smt->value, 'santri_ids' => $santri === null ? null : [$santri]]);

        return response($this->rapor->profil($hasil->data), 200, $this->kepala('profil-'.Str::slug($kelas->nama).'-s'.$smt->value.($santri ? '-'.$santri : '').'.pdf'));
    }

    /**
     * Rapor 2 versi (Tahap 12D-1): Buku Rapor Pondok TMI atau Rapor Kurikulum Merdeka sesuai tipe rombel; ?bagian=… & ?santri=ID.
     * Menerbitkan kode verifikasi R./ASTS./KHS. lewat CetakDokumenRapor (R1, diaudit).
     */
    public function raporDokumen(Request $request, Kelas $kelas, int $semester): Response
    {
        $smt = Semester::tryFrom($semester) ?? abort(404);
        $santri = $request->integer('santri') ?: null;
        $bawaan = $kelas->tipe_rombel === TipeRombel::PondokTmi ? CetakDokumenRapor::BUKU : CetakDokumenRapor::BAGIAN_FORMAL;
        $bagian = array_values(array_filter(explode(',', (string) $request->query('bagian', implode(',', $bawaan)))));
        $hasil = $this->jalankan($request, app(CetakDokumenRapor::class), [
            'kelas_id' => $kelas->id, 'semester' => $smt->value, 'bagian' => $bagian, 'santri_ids' => $santri === null ? null : [$santri],
        ]);

        $pdf = $hasil->data['versi'] === 'pondok' ? $this->rapor->pondok($hasil->data['buku'], $hasil->data['bagian']) : $this->rapor->formal($hasil->data['buku'], $hasil->data['bagian']);

        return response($pdf, 200, $this->kepala('rapor-'.$hasil->data['versi'].'-'.Str::slug($kelas->nama).'-s'.$smt->value.($santri ? '-'.$santri : '').'.pdf'));
    }

    public function legger(Request $request, Kelas $kelas, int $semester, string $format): Response|BinaryFileResponse
    {
        $smt = Semester::tryFrom($semester) ?? abort(404);
        abort_unless(in_array($format, ['pdf', 'xlsx'], true), 404);
        $this->catat($request, ['jenis' => CatatUnduhAkademik::LEGGER, 'kelas_id' => $kelas->id, 'semester' => $smt->value, 'format' => $format]);
        $nama = 'legger-'.Str::slug($kelas->nama).'-s'.$smt->value;

        if ($format === 'xlsx') {
            return $this->excel($this->dokumen->leggerExcel($kelas, $smt), $nama);
        }

        return response($this->dokumen->leggerPdf($kelas, $smt), 200, $this->kepala($nama.'.pdf'));
    }

    public function transkrip(Request $request, Transkrip $transkrip, DokumenKelulusan $pdf): Response
    {
        $this->catat($request, ['jenis' => CatatUnduhAkademik::TRANSKRIP, 'transkrip_id' => $transkrip->id]);

        return response($pdf->transkrip($transkrip), 200, $this->kepala('transkrip-'.Str::slug(str_replace('/', '-', $transkrip->nomor)).'.pdf'));
    }

    public function skl(Request $request, Skl $skl): Response
    {
        $this->catat($request, ['jenis' => CatatUnduhAkademik::SKL, 'skl_id' => $skl->id]);

        return response($this->dokumen->skl($skl), 200, $this->kepala('skl-'.Str::slug(str_replace('/', '-', $skl->nomor)).'.pdf'));
    }

    public function kartuUjian(Request $request, Ujian $ujian): Response
    {
        $this->catat($request, ['jenis' => CatatUnduhAkademik::KARTU_UJIAN, 'ujian_id' => $ujian->id]);
        $peserta = $ujian->peserta()->with(['santri' => fn ($q) => $q->withoutGlobalScopes(), 'kelas' => fn ($q) => $q->withoutGlobalScopes()])->get()
            ->sortBy(fn ($p): string => $p->kelas->nama.'|'.$p->santri->nama)->values();
        abort_if($peserta->isEmpty(), 404, 'Ujian belum diterbitkan.');

        return response($this->dokumen->kartuUjian($ujian, $peserta), 200, $this->kepala('kartu-ujian-'.Str::slug($ujian->judul).'.pdf'));
    }

    /** Kartu peserta event ber-QR (Tahap 12C-1): ?kelas=ID atau ?peserta=ID untuk sebagian. */
    public function kartuEvent(Request $request, UjianEvent $ujianEvent): Response
    {
        $hasil = $this->jalankan($request, app(CatatCetakKartu::class), array_filter([
            'ujian_event_id' => $ujianEvent->id,
            'kelas_id' => $request->integer('kelas') ?: null,
            'peserta_id' => $request->integer('peserta') ?: null,
        ]));

        return response($this->dokumen->kartuEvent($ujianEvent, $hasil->data['peserta_ids']), 200, $this->kepala('kartu-peserta-'.Str::slug($ujianEvent->nama).'.pdf'));
    }

    /** Rekap nilai satu jadwal CBT (Tahap 12C-1): ?kelas=ID untuk satu rombel. */
    public function rekapCbt(Request $request, DokumenCbt $cbt, Ujian $ujian, string $format): Response|BinaryFileResponse
    {
        abort_unless($ujian->bank_soal_id !== null, 404);
        $kelas = $request->integer('kelas') ?: null;
        $this->catat($request, ['jenis' => CatatUnduhAkademik::REKAP_CBT, 'ujian_id' => $ujian->id, 'kelas_id' => $kelas, 'format' => $format]);
        $nama = 'rekap-cbt-'.Str::slug($ujian->judul);

        return $format === 'xlsx' ? $this->excel($cbt->rekapExcel($ujian, $kelas), $nama) : response($cbt->rekapPdf($ujian, $kelas), 200, $this->kepala($nama.'.pdf'));
    }

    /** Leger CBT satu rombel: semua CBT di event atau semester yang sama dengan jadwal ini. */
    public function legerCbt(Request $request, DokumenCbt $cbt, Ujian $ujian, Kelas $kelas, string $format): Response|BinaryFileResponse
    {
        abort_unless($ujian->bank_soal_id !== null, 404);
        $this->catat($request, ['jenis' => CatatUnduhAkademik::LEGER_CBT, 'ujian_id' => $ujian->id, 'kelas_id' => $kelas->id, 'format' => $format]);
        $nama = 'leger-cbt-'.Str::slug($kelas->nama);

        return $format === 'xlsx' ? $this->excel($cbt->legerExcel($ujian, $kelas), $nama) : response($cbt->legerPdf($ujian, $kelas), 200, $this->kepala($nama.'.pdf'));
    }

    private function excel(string $path, string $nama): BinaryFileResponse
    {
        return response()->download($path, $nama.'.xlsx', ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
    }

    /** RPP / I'dad Tadris (Tahap 12B). */
    public function rencanaAjar(Request $request, RencanaAjar $rencanaAjar): Response
    {
        $this->catat($request, ['jenis' => CatatUnduhAkademik::RENCANA_AJAR, 'rencana_ajar_id' => $rencanaAjar->id]);

        return response($this->dokumen->rencanaAjar($rencanaAjar), 200, $this->kepala($rencanaAjar->jenis->value.'-'.Str::slug($rencanaAjar->kelas->nama).'-'.$rencanaAjar->id.'.pdf'));
    }

    /** @param  array<string, mixed>  $input */
    private function catat(Request $request, array $input): void
    {
        $this->jalankan($request, app(CatatUnduhAkademik::class), array_filter($input, fn (mixed $v): bool => $v !== null));
    }

    /** @param  array<string, mixed>  $input */
    private function jalankan(Request $request, Action $action, array $input): ActionResult
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $hasil = $this->runner->run($action, Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), $input);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak mengunduh dokumen ini.');
        } catch (ValidationException $e) {
            abort(422, implode(' ', $e->validator->errors()->all()));
        }

        abort_unless($hasil->isOk(), 403, (string) $hasil->message);

        return $hasil;
    }

    /** @return array<string, string> */
    private function kepala(string $nama): array
    {
        return [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nama.'"',
            'Cache-Control' => 'private, no-store',
        ];
    }
}
