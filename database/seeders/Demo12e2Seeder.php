<?php

namespace Database\Seeders;

use App\Actions\Action;
use App\Actions\Potensi\Iq\InputIqEksternal;
use App\Actions\Potensi\Iq\VerifikasiIqEksternal;
use App\Actions\Potensi\Master\SimpanInstrumen;
use App\Actions\Potensi\Persetujuan\SimpanPersetujuanPotensi;
use App\Actions\Potensi\Portal\MulaiLembarPotensi;
use App\Actions\Potensi\Portal\SelesaikanLembarPotensi;
use App\Actions\Potensi\Profil\SetujuiProfilPotensi;
use App\Actions\Potensi\Profil\SusunProfilPotensi;
use App\Actions\Potensi\Sesi\BuatSesiPotensi;
use App\Actions\Potensi\Sesi\UbahStatusSesiPotensi;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\CaraPersetujuanPotensi;
use App\Enums\MetodeSkorPotensi;
use App\Enums\Semester;
use App\Enums\StatusSesiPotensi;
use App\Models\DokumenVerifikasi;
use App\Models\Kelas;
use App\Models\PotensiInstrumen;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Models\User;
use App\Support\Potensi\Mulberry32;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demo Tahap 12E-2 di kelas 1A: persetujuan wali (anak ketiga akun wali demo dan sebagian kelas sengaja belum), sesi EQ, EQ_WALI, SQ, dan penalaran,
 * dua hasil IQ (satu terverifikasi), serta profil disetujui dan draf. Akun santri@nuqth.test punya angket SQ yang belum diisi.
 * Semua data fiktif dan deterministik dari id santri. Idempoten: berhenti bila sesinya sudah ada.
 */
class Demo12e2Seeder extends Seeder
{
    public const EQ = 'Pemetaan EQ Semester Ganjil';

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;
        $kelas = Kelas::query()->withoutGlobalScopes()->with('waliKelas')->where('nama', '1A')->whereHas('unit', fn ($u) => $u->withoutGlobalScopes()->where('kode', 'TMI'))
            ->whereHas('tahunAjaran', fn ($t) => $t->withoutGlobalScopes()->where('is_aktif', true))->first();
        $konselor = User::query()->where('email', 'konselor@nuqth.test')->first();
        $waliDemo = User::query()->where('email', 'wali-santri@nuqth.test')->first();

        if ($kelas === null || $konselor === null || $waliDemo === null || PotensiSesi::query()->withoutGlobalScopes()->where('nama', self::EQ)->exists()) {
            return;
        }

        $bk = Actor::fromUser($konselor);
        $wali = Actor::fromUser($waliDemo);

        $semula = Carbon::getTestNow();

        try {
            DB::transaction(function () use ($kelas, $bk, $wali): void {
                Carbon::setTestNow(Carbon::parse('2026-09-07 09:00'));

                foreach (PotensiInstrumen::query()->withoutGlobalScopes()->whereNull('unit_id')->whereIn('kode', ['EQ', 'EQ_WALI', 'SQ', 'PENALARAN'])->pluck('id') as $id) {
                    $this->jalankan(SimpanInstrumen::class, ['instrumen_id' => $id, 'aktif' => true]);
                }

                $eq = $this->sesi($kelas, 'EQ', self::EQ);
                $eqWali = $this->sesi($kelas, 'EQ_WALI', 'Pengamatan EQ Wali Asuh 1A');
                $sq = $this->sesi($kelas, 'SQ', 'Refleksi SQ Semester Ganjil');
                $nalar = $this->sesi($kelas, 'PENALARAN', 'Tes Penalaran 1A');

                // Urutan: tiga anak akun wali demo lebih dulu, lalu teman sekelasnya.
                $anak = Santri::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->whereHas('wali', fn ($w) => $w->where('user_id', $wali->userId))->orderBy('id')->limit(3)->get();
                $peserta = $anak->concat($eq->peserta()->whereNotIn('id', $anak->pluck('id'))->take(11))->values();
                $berizin = $peserta->forget(2)->values()->take(11); // anak ketiga belum disetujui

                foreach ($berizin as $i => $s) {
                    $cakupan = $i < 6 ? ['EQ', 'SQ', 'IQ', 'PENALARAN'] : ['EQ', 'SQ'];
                    $i < 2
                        ? $this->jalankan(SimpanPersetujuanPotensi::class, ['santri_id' => $s->id, 'cakupan' => $cakupan, 'cara' => CaraPersetujuanPotensi::Aplikasi->value], $wali)
                        : $this->jalankan(SimpanPersetujuanPotensi::class, ['santri_id' => $s->id, 'cakupan' => $cakupan, 'cara' => CaraPersetujuanPotensi::FormulirKertas->value,
                            'bukti_path' => $this->pdf(SimpanPersetujuanPotensi::FOLDER, 'Formulir persetujuan (data demo)'), 'tanggal' => '2026-09-05'], $bk);
                }

                $waliKelas = User::query()->find($kelas->waliKelas?->user_id);

                foreach ($berizin as $i => $s) {
                    if ($i < 10) {
                        $this->isi($eq, $s, 480 + $i * 13);
                    }

                    // Santri pertama (akun demo) sengaja belum mengisi SQ.
                    if ($i > 0 && $i < 9) {
                        $this->isi($sq, $s, 420 + $i * 11);
                    }

                    if ($i > 0 && $i < 6) {
                        $this->isi($nalar, $s, 700 + $i * 20);
                    }

                    if ($i < 6 && $waliKelas !== null) {
                        $this->isi($eqWali, $s, 150, Actor::fromUser($waliKelas));
                    }
                }

                Carbon::setTestNow(Carbon::parse('2026-10-12 10:00'));
                $iq = $this->iq($berizin[1], 118, 'Di atas rata-rata', $bk);
                $this->iq($berizin[2], 104, 'Rata-rata', $bk);
                $this->jalankan(VerifikasiIqEksternal::class, ['iq_id' => $iq, 'ringkasan_untuk_wali_kelas' => 'Ananda cepat menangkap pola dan hubungan sebab akibat. Beri soal terbuka dan tantangan bertahap, serta waktu cukup untuk menjelaskan caranya.'], $bk);

                foreach ([0 => false, 1 => true, 2 => true, 3 => false] as $i => $setujui) {
                    $id = $this->jalankan(SusunProfilPotensi::class, ['santri_id' => $berizin[$i]->id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'semester' => Semester::Ganjil->value], $bk)->data['profil_id'];

                    if ($setujui) {
                        $this->jalankan(SetujuiProfilPotensi::class, ['profil_id' => $id], $bk);
                    }
                }
            });
        } finally {
            Carbon::setTestNow($semula);
        }

        foreach (['EQ.', 'SQ.', 'PP.'] as $awalan) {
            $this->command?->info("Contoh QR {$awalan}: ".DokumenVerifikasi::query()->withoutGlobalScopes()->where('kode', 'like', $awalan.'%')->value('kode'));
        }
    }

    private function sesi(Kelas $kelas, string $instrumen, string $nama): PotensiSesi
    {
        $id = $this->jalankan(BuatSesiPotensi::class, [
            'unit_id' => $kelas->unit_id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'semester' => Semester::Ganjil->value,
            'instrumen_id' => PotensiInstrumen::query()->withoutGlobalScopes()->whereNull('unit_id')->where('kode', $instrumen)->where('aktif', true)->firstOrFail()->id,
            'nama' => $nama, 'kelas_ids' => [$kelas->id], 'tampil_hasil' => true,
        ])->data['sesi_id'];
        $this->jalankan(UbahStatusSesiPotensi::class, ['sesi_id' => $id, 'status' => StatusSesiPotensi::Aktif->value]);

        return PotensiSesi::query()->withoutGlobalScopes()->findOrFail($id);
    }

    private function isi(PotensiSesi $sesi, Santri $santri, int $detik, ?Actor $actor = null): void
    {
        $lembar = $this->jalankan(MulaiLembarPotensi::class, ['sesi_id' => $sesi->id, 'santri_id' => $santri->id], $actor)->data['lembar_id'];
        Carbon::setTestNow(Carbon::now()->addSeconds($detik));
        $this->jalankan(SelesaikanLembarPotensi::class, ['lembar_id' => $lembar, 'jawaban' => $this->jawaban($sesi, $santri)], $actor);
    }

    /**
     * Kecenderungan tetap per santri dan dimensi, dengan sedikit variasi antarbutir.
     *
     * @return array<string, int|string>
     */
    private function jawaban(PotensiSesi $sesi, Santri $santri): array
    {
        $sifat = new Mulberry32($santri->id * 7919 + $sesi->instrumen_id);
        $acak = new Mulberry32($santri->id * 104729 + $sesi->id);
        $dasar = $jawaban = [];

        foreach ($sesi->instrumen->dimensiPakai() as $d) {
            $dasar[$d->kode] = $sifat->acak();
        }

        foreach ($sesi->instrumen->butirPakai() as $b) {
            if ($sesi->instrumen->metode_skor === MetodeSkorPotensi::JumlahBenar) {
                $jawaban[$b->kode_butir] = $acak->acak() < 0.65 ? (string) $b->kunci : (string) $b->opsi[(int) floor($acak->acak() * count($b->opsi))]['id'];

                continue;
            }

            $nilai = max(1, min(4, (int) round(1.9 + 1.8 * $dasar[$b->kode_dimensi] + 0.9 * ($acak->acak() - 0.5))));
            $jawaban[$b->kode_butir] = $b->arah === 'NEGATIF' ? 5 - $nilai : $nilai;
        }

        return $jawaban;
    }

    private function iq(Santri $santri, int $skor, string $klasifikasi, Actor $bk): int
    {
        return $this->jalankan(InputIqEksternal::class, [
            'santri_id' => $santri->id, 'lampiran_path' => $this->pdf(InputIqEksternal::UNGGAHAN, 'Laporan psikolog (data demo, bukan hasil asli)'), 'tanggal_tes' => '2026-09-26', 'alat_tes' => 'CFIT 3A', 'skala_skor' => 'Cattell (SD 16)',
            'skor_iq' => $skor, 'klasifikasi_iq' => $klasifikasi, 'aspek_iq' => [['nama' => 'Klasifikasi pola', 'nilai' => 'Baik'], ['nama' => 'Penalaran deret', 'nilai' => 'Cukup']],
            'rekomendasi_psikolog' => 'Perbanyak latihan pemecahan masalah dengan bahan nyata.', 'psikolog_nama' => 'Psikolog Demo, M.Psi.', 'psikolog_sipp' => 'SIPP-DEMO-0001', 'lembaga' => 'Biro Psikologi Demo',
        ], $bk)->data['iq_id'];
    }

    private function pdf(string $folder, string $judul): string
    {
        $path = $folder.'/demo-'.Str::random(12).'.pdf';
        Storage::disk('local')->put($path, Pdf::loadHTML('<h2>'.e($judul).'</h2><p>Berkas contoh untuk lingkungan demo.</p>')->output());

        return $path;
    }

    /**
     * @param  class-string<Action>  $aksi
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $aksi, array $input, ?Actor $actor = null): ActionResult
    {
        $r = $this->runner->run(app($aksi), $actor ?? Actor::system(), $input);

        return $r->isOk() ? $r : throw new RuntimeException("Data demo potensi lanjutan gagal: {$r->message}");
    }
}
