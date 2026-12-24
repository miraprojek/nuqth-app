<?php

namespace Database\Seeders;

use App\Actions\Action;
use App\Actions\Potensi\Grouping\SimpanGroupingPotensi;
use App\Actions\Potensi\Master\SimpanInstrumen;
use App\Actions\Potensi\Portal\MulaiLembarPotensi;
use App\Actions\Potensi\Portal\SelesaikanLembarPotensi;
use App\Actions\Potensi\Portal\SimpanAutosavePotensi;
use App\Actions\Potensi\Sesi\BuatSesiPotensi;
use App\Actions\Potensi\Sesi\UbahStatusSesiPotensi;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\MetodeGrouping;
use App\Enums\Semester;
use App\Enums\StatusSesiPotensi;
use App\Models\Kelas;
use App\Models\PotensiHasil;
use App\Models\PotensiInstrumen;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Models\Unit;
use App\Models\User;
use App\Support\Potensi\Mulberry32;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data demo Tahap 12E-1: satu sesi KM selesai (1A & 1B, 40 hasil ber-QR), satu sesi KM aktif (1A & 2A), angket orang tua dan wali kelas
 * untuk triangulasi, serta satu pembagian kelompok. Akun santri@nuqth.test punya hasil lama dan satu angket yang belum diisi.
 * Jawaban dibuat deterministik dari id santri. Idempoten: sesi bernama sama tidak dibuat ulang.
 */
class Demo12e1Seeder extends Seeder
{
    public const SELESAI = 'Pemetaan KM Awal Tahun';

    public const AKTIF = 'Pemetaan KM Tengah Semester';

    private ActionRunner $runner;

    public function run(ActionRunner $runner): void
    {
        $this->runner = $runner;
        $tmi = Unit::query()->where('kode', 'TMI')->first();
        $kelas = Kelas::query()->withoutGlobalScopes()->with('waliKelas')->where('unit_id', $tmi?->id)->whereIn('nama', ['1A', '1B', '2A'])
            ->whereHas('tahunAjaran', fn ($t) => $t->withoutGlobalScopes()->where('is_aktif', true))->get()->keyBy('nama');

        if ($tmi === null || $kelas->count() < 3 || PotensiSesi::query()->withoutGlobalScopes()->where('nama', self::SELESAI)->exists()) {
            return;
        }

        $semula = Carbon::getTestNow();

        try {
            DB::transaction(function () use ($tmi, $kelas): void {
                // Waktu mundur supaya durasi mengisi wajar dan riwayat dua periode terbaca.
                Carbon::setTestNow(Carbon::parse('2026-08-10 08:00'));
                $selesai = $this->sesi($tmi, 'KM', self::SELESAI, [$kelas['1A']->id, $kelas['1B']->id]);

                foreach ($selesai->peserta()->groupBy('kelas_id') as $anggota) {
                    foreach ($anggota->take(20)->values() as $i => $s) {
                        // Satu contoh jawaban seragam dan satu contoh terlalu cepat, agar lencana Tinjau ada isinya.
                        $this->isi($selesai, $s, 1, $i === 18 ? 1.0 : null, $i === 19 ? 40 : 600 + $i * 17);
                    }
                }

                $this->jalankan(UbahStatusSesiPotensi::class, ['sesi_id' => $selesai->id, 'status' => StatusSesiPotensi::Ditutup->value]);
                $this->jalankan(SimpanGroupingPotensi::class, ['sesi_id' => $selesai->id, 'kelas_id' => $kelas['1A']->id, 'nama' => 'Kelompok Proyek IPA', 'metode' => MetodeGrouping::Heterogen->value, 'jumlah' => 4, 'seed' => 2026]);
                $this->pengamat($tmi, $kelas['1A']);

                Carbon::setTestNow(Carbon::parse('2026-10-05 08:00'));
                $aktif = $this->sesi($tmi, 'KM', self::AKTIF, [$kelas['1A']->id, $kelas['2A']->id]);

                foreach ($aktif->peserta()->whereNotIn('user_id', User::query()->where('email', 'santri@nuqth.test')->pluck('id'))->take(12)->values() as $i => $s) {
                    $i < 9 ? $this->isi($aktif, $s, 2, null, 700 + $i * 11) : $this->mulaiSaja($aktif, $s);
                }
            });
        } finally {
            Carbon::setTestNow($semula);
        }

        $this->command?->info('Contoh QR laporan KM: '.PotensiHasil::query()->withoutGlobalScopes()->whereNotNull('dokumen_verifikasi_id')->firstOrFail()->verifikasi?->kode);
    }

    /** @param  list<int>  $kelasIds */
    private function sesi(Unit $unit, string $instrumen, string $nama, array $kelasIds): PotensiSesi
    {
        $id = $this->jalankan(BuatSesiPotensi::class, [
            'unit_id' => $unit->id, 'tahun_ajaran_id' => Kelas::query()->withoutGlobalScopes()->findOrFail($kelasIds[0])->tahun_ajaran_id, 'semester' => Semester::Ganjil->value,
            'instrumen_id' => PotensiInstrumen::query()->withoutGlobalScopes()->whereNull('unit_id')->where('kode', $instrumen)->firstOrFail()->id,
            'nama' => $nama, 'kelas_ids' => $kelasIds, 'tampil_hasil' => true,
        ])->data['sesi_id'];
        $this->jalankan(UbahStatusSesiPotensi::class, ['sesi_id' => $id, 'status' => StatusSesiPotensi::Aktif->value]);

        return PotensiSesi::query()->withoutGlobalScopes()->findOrFail($id);
    }

    /** Orang tua demo mengisi untuk dua anaknya; wali kelas 1A mengisi untuk enam santri. Anak ketiga dibiarkan agar formulirnya bisa dicoba. */
    private function pengamat(Unit $unit, Kelas $kelas): void
    {
        // Master bawaan hanya mengaktifkan KM; angket pengamat dinyalakan pondok bila dibutuhkan.
        foreach (PotensiInstrumen::query()->withoutGlobalScopes()->whereNull('unit_id')->whereIn('kode', ['KM_ORTU', 'KM_GURU'])->pluck('id') as $id) {
            $this->jalankan(SimpanInstrumen::class, ['instrumen_id' => $id, 'aktif' => true]);
        }

        $ortu = $this->sesi($unit, 'KM_ORTU', 'Pengamatan Orang Tua 1A', [$kelas->id]);
        $guru = $this->sesi($unit, 'KM_GURU', 'Pengamatan Wali Kelas 1A', [$kelas->id]);
        $wali = User::query()->where('email', 'wali-santri@nuqth.test')->first();
        $anak = Santri::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->whereHas('wali', fn ($w) => $w->where('user_id', $wali?->id))->orderBy('id')->limit(2)->get();

        foreach ($wali === null ? [] : $anak as $s) {
            $this->isi($ortu, $s, 3, null, 300, Actor::fromUser($wali));
        }

        $waliKelas = User::query()->find($kelas->waliKelas?->user_id);

        foreach ($waliKelas === null ? [] : $guru->peserta()->take(6) as $s) {
            $this->isi($guru, $s, 4, null, 240, Actor::fromUser($waliKelas));
        }
    }

    private function isi(PotensiSesi $sesi, Santri $santri, int $putaran, ?float $seragam, int $detik, ?Actor $actor = null): void
    {
        $lembar = $this->jalankan(MulaiLembarPotensi::class, ['sesi_id' => $sesi->id, 'santri_id' => $santri->id], $actor)->data['lembar_id'];
        Carbon::setTestNow(Carbon::now()->addSeconds($detik));
        $this->jalankan(SelesaikanLembarPotensi::class, ['lembar_id' => $lembar, 'jawaban' => $this->jawaban($sesi, $santri, $putaran, $seragam)], $actor);
    }

    private function mulaiSaja(PotensiSesi $sesi, Santri $santri): void
    {
        $lembar = $this->jalankan(MulaiLembarPotensi::class, ['sesi_id' => $sesi->id, 'santri_id' => $santri->id])->data['lembar_id'];
        $this->jalankan(SimpanAutosavePotensi::class, ['lembar_id' => $lembar, 'jawaban' => array_slice($this->jawaban($sesi, $santri, 2, null), 0, 20 + $santri->id % 40, true)]);
    }

    /**
     * Kecenderungan tetap per santri (sama di semua putaran), dengan sedikit variasi antar-pengisian.
     *
     * @return array<string, int>
     */
    private function jawaban(PotensiSesi $sesi, Santri $santri, int $putaran, ?float $seragam): array
    {
        $sifat = new Mulberry32($santri->id * 7919);
        $acak = new Mulberry32($santri->id * 104729 + $putaran);
        $peluang = $jawaban = [];

        foreach ($sesi->instrumen->dimensiPakai() as $d) {
            $peluang[$d->kode] = $seragam ?? 0.3 + 0.65 * $sifat->acak();
        }

        foreach ($sesi->instrumen->butirPakai() as $b) {
            $jawaban[$b->kode_butir] = $acak->acak() < $peluang[$b->kode_dimensi] ? 1 : 0;
        }

        return $jawaban;
    }

    /**
     * @param  class-string<Action>  $aksi
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $aksi, array $input, ?Actor $actor = null): ActionResult
    {
        $r = $this->runner->run(app($aksi), $actor ?? Actor::system(), $input);

        return $r->isOk() ? $r : throw new RuntimeException("Data demo potensi gagal: {$r->message}");
    }
}
