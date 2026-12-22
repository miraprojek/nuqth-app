<?php

namespace App\Livewire\TugasUjian;

use App\Actions\Lisan\FinalkanMajelis;
use App\Actions\Lisan\KoreksiNilaiLisan;
use App\Actions\Lisan\SimpanNilaiLisan;
use App\Actions\Lisan\UbahGiliran;
use App\Enums\PeranPenguji;
use App\Enums\StatusGiliran;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanNilai;
use App\Models\UjianLisanPenguji;
use App\Support\Lisan\NilaiLisan;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mode Penguji di HP (Tahap 12C-2, D-158): antrean majelis, penilaian per aspek pada skala template, selesai &
 * panggil berikutnya, koreksi & finalisasi oleh ketua. Akses = penugasan penguji (pegawai atau santri senior).
 */
#[Layout('layouts.tugas')]
#[Title('Mode Penguji')]
final class ModePenguji extends Component
{
    use JalankanAksi;

    #[Locked]
    public int $majelisId = 0;

    /** @var array<int, array<string, float|string|null>> giliran → aspek → nilai */
    public array $nilai = [];

    /** @var array{giliran: int|null, koreksi: string, alasan: string} */
    public array $koreksi = ['giliran' => null, 'koreksi' => '', 'alasan' => ''];

    public function mount(int $majelis): void
    {
        $m = UjianLisanMajelis::query()->find($majelis);
        abort_unless($m !== null && $this->penguji($m) !== null, 403, 'Anda tidak bertugas di majelis ini.');
        $this->majelisId = $m->id;
    }

    private function majelis(): UjianLisanMajelis
    {
        return UjianLisanMajelis::query()->with(['event', 'pos.mapel', 'kelompok'])->findOrFail($this->majelisId);
    }

    private function penguji(UjianLisanMajelis $m): ?UjianLisanPenguji
    {
        return NilaiLisan::penguji($this->actor(), $m);
    }

    public function ubah(int $giliran, string $aksi, ?string $kehadiran = null): void
    {
        $this->aksi(app(UbahGiliran::class), array_filter(['ujian_lisan_giliran_id' => $giliran, 'aksi' => $aksi, 'kehadiran' => $kehadiran]));
    }

    /** Simpan nilai saya untuk giliran ini; bila $selesai, tutup giliran lalu panggil antrean berikutnya. */
    public function simpan(int $giliran, bool $selesai = false): void
    {
        $isi = array_map(fn (mixed $v): ?string => $v === '' || $v === null ? null : str_replace(',', '.', (string) $v), $this->nilai[$giliran] ?? []);

        if ($isi === [] || $this->aksi(app(SimpanNilaiLisan::class), ['ujian_lisan_giliran_id' => $giliran, 'nilai' => $isi]) === null || ! $selesai) {
            return;
        }

        if ($this->aksi(app(UbahGiliran::class), ['ujian_lisan_giliran_id' => $giliran, 'aksi' => 'selesai']) === null) {
            return;
        }

        $berikut = UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $this->majelisId)->where('status', StatusGiliran::Menunggu)->orderBy('posisi')->first();

        if ($berikut !== null) {
            $this->aksi(app(UbahGiliran::class), ['ujian_lisan_giliran_id' => $berikut->id, 'aksi' => 'panggil']);
        }
    }

    public function bukaKoreksi(int $giliran): void
    {
        $this->koreksi = ['giliran' => $giliran, 'koreksi' => '', 'alasan' => ''];
    }

    public function simpanKoreksi(): void
    {
        if ($this->koreksi['giliran'] !== null && $this->aksi(app(KoreksiNilaiLisan::class), ['ujian_lisan_giliran_id' => $this->koreksi['giliran'],
            'koreksi' => $this->koreksi['koreksi'] === '' ? null : str_replace(',', '.', $this->koreksi['koreksi']), 'alasan' => $this->koreksi['alasan']]) !== null) {
            $this->koreksi = ['giliran' => null, 'koreksi' => '', 'alasan' => ''];
        }
    }

    public function finalkan(): void
    {
        $this->aksi(app(FinalkanMajelis::class), ['ujian_lisan_majelis_id' => $this->majelisId]);
    }

    public function render(): View
    {
        $m = $this->majelis();
        $saya = $this->penguji($m);
        abort_if($saya === null, 403);
        $giliran = UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $m->id)->with('peserta.santri:id,nama')->orderBy('posisi')->get();
        $milikSaya = UjianLisanNilai::query()->whereIn('ujian_lisan_giliran_id', $giliran->modelKeys())->where('ujian_lisan_penguji_id', $saya->id)->get()
            ->groupBy('ujian_lisan_giliran_id');

        foreach ($giliran as $g) {
            foreach ($milikSaya[$g->id] ?? [] as $n) {
                $this->nilai[$g->id][$n->aspek_kode] ??= (float) $n->nilai;
            }
        }

        $t = $m->pos->template_json;

        return view('livewire.tugas-ujian.mode-penguji', [
            'm' => $m, 'saya' => $saya, 'ketua' => $saya->peran === PeranPenguji::Ketua, 'giliran' => $giliran, 'final' => $m->final_pada !== null,
            'aspek' => array_values(array_filter($t['aspek'], fn (array $a): bool => ! $saya->aspek_kode || in_array($a['kode'], $saya->aspek_kode, true))),
            'skala' => range((int) $t['skala_min'], (int) $t['skala_maks']), 'predikat' => $t['predikat'] ?? [],
        ]);
    }
}
