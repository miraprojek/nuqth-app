<?php

namespace App\Livewire\Potensi;

use App\Actions\Potensi\Portal\MulaiLembarPotensi;
use App\Actions\Potensi\Portal\SelesaikanLembarPotensi;
use App\Actions\Potensi\Portal\SimpanAutosavePotensi;
use App\Enums\RespondenPotensi;
use App\Enums\StatusLembarPotensi;
use App\Livewire\TugasUjian\JalankanAksi;
use App\Models\PotensiButir;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Support\Portal\KonteksPortal;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Pengisian angket potensi di HP untuk santri, wali, dan guru (Tahap 12E-1). Browser hanya menerima kode butir, teks, dan
 * jawabannya sendiri; dimensi dan kunci butir tidak pernah dikirim. Jawaban disimpan sebagai peta lengkap (idempoten).
 */
#[Layout('layouts.tugas')]
#[Title('Angket')]
final class IsiAngket extends Component
{
    use JalankanAksi;

    private const SKALA = [
        'YA_TIDAK' => [['v' => 1, 't' => 'Ya'], ['v' => 0, 't' => 'Tidak']],
        'LIKERT_4' => [['v' => 1, 't' => 'Sangat Tidak Sesuai'], ['v' => 2, 't' => 'Tidak Sesuai'], ['v' => 3, 't' => 'Sesuai'], ['v' => 4, 't' => 'Sangat Sesuai']],
        'LIKERT_5' => [['v' => 1, 't' => 'Sangat Tidak Sesuai'], ['v' => 2, 't' => 'Tidak Sesuai'], ['v' => 3, 't' => 'Netral'], ['v' => 4, 't' => 'Sesuai'], ['v' => 5, 't' => 'Sangat Sesuai']],
    ];

    #[Locked]
    public int $sesiId = 0;

    #[Locked]
    public int $santriId = 0;

    #[Locked]
    public ?int $lembarId = null;

    public function mount(int $sesi, ?int $santri = null): void
    {
        $data = PotensiSesi::query()->withoutGlobalScope('unit')->findOrFail($sesi);
        $portal = $santri === null;
        abort_if($portal === $data->responden->staf(), 404);
        $santri ??= app(KonteksPortal::class)->santri()?->id;
        abort_unless($santri !== null && AksesPotensi::bolehMengisi($this->actor(), $data, $santri), 403);

        $this->sesiId = $data->id;
        $this->santriId = $santri;
        $slot = PotensiLembar::buatSlot($data->id, $santri, $data->responden, $data->responden === RespondenPotensi::Santri ? null : auth()->id());
        $this->lembarId = PotensiLembar::query()->withoutGlobalScope('unit')->where('slot', $slot)->value('id');

        $lembar = $this->lembar();

        if ($lembar?->status === StatusLembarPotensi::Selesai) {
            $this->redirect($this->kembali());
        } elseif ($lembar?->tenggat()?->isPast()) {
            $this->selesai([], true); // waktu tes habis saat halaman tertutup: kirim jawaban yang sudah tersimpan
        }
    }

    public function mulai(): void
    {
        $this->lembarId = $this->aksi(app(MulaiLembarPotensi::class), ['sesi_id' => $this->sesiId, 'santri_id' => $this->santriId])->data['lembar_id'] ?? null;

        if ($this->lembarId !== null) {
            $this->kabar = null;
        }
    }

    /**
     * @param  array<string, mixed>  $jawaban
     * @return array{ok: bool, pesan: string|null, progres: int|null}
     */
    #[Renderless]
    public function simpan(array $jawaban): array
    {
        $hasil = $this->aksi(app(SimpanAutosavePotensi::class), ['lembar_id' => $this->lembarId, 'jawaban' => $jawaban]);
        $pesan = $hasil === null ? ($this->kabar['teks'] ?? 'Belum tersimpan.') : null;
        $this->kabar = null;

        return ['ok' => $hasil !== null, 'pesan' => $pesan, 'progres' => $hasil->data['progres'] ?? null];
    }

    /** @param  array<string, mixed>  $jawaban */
    public function selesai(array $jawaban, bool $tetapKirim = false): void
    {
        if ($this->aksi(app(SelesaikanLembarPotensi::class), ['lembar_id' => $this->lembarId, 'jawaban' => $jawaban, 'tetap_kirim' => $tetapKirim]) !== null) {
            session()->flash('kabar', 'Terima kasih, jawaban sudah terkirim.');
            $this->redirect($this->kembali());
        }
    }

    private function lembar(): ?PotensiLembar
    {
        return $this->lembarId === null ? null : PotensiLembar::query()->withoutGlobalScope('unit')->findOrFail($this->lembarId);
    }

    private function kembali(): string
    {
        return $this->sesi()->responden->staf() ? route('angket-guru') : route('portal.potensi');
    }

    private function sesi(): PotensiSesi
    {
        return PotensiSesi::query()->withoutGlobalScope('unit')->with('instrumen')->findOrFail($this->sesiId);
    }

    public function render(): View
    {
        $sesi = $this->sesi();
        $lembar = $this->lembar();
        $ganda = $sesi->instrumen->skala === 'PILIHAN_GANDA';
        // Hanya kode, teks, dan pilihan: dimensi, arah, dan kunci tidak boleh ikut terkirim.
        $butir = $lembar === null ? collect() : $sesi->instrumen->butirPakai()->keyBy('kode_butir')->map(fn (PotensiButir $b): array => ['id' => $b->kode_butir, 'teks' => $b->teks]
            + ($ganda ? ['opsi' => array_map(fn (array $o): array => ['v' => (string) $o['id'], 't' => (string) $o['teks']], $b->opsi ?? [])] : []));

        return view('livewire.potensi.isi-angket', [
            'sesi' => $sesi,
            'instrumen' => $sesi->instrumen,
            'santri' => Santri::query()->withoutGlobalScopes()->findOrFail($this->santriId),
            'jumlah' => $lembar === null ? $sesi->instrumen->butirPakai()->count() : count($lembar->urutan),
            'butir' => $lembar === null ? null : array_values(array_filter(array_map(fn (string $k): ?array => $butir->get($k), $lembar->urutan))),
            'jawaban' => (object) ($lembar->jawaban ?? []),
            'skala' => self::SKALA[$sesi->instrumen->skala] ?? [],
            'sisa' => $lembar?->tenggat() === null ? null : max(0, (int) now()->diffInSeconds($lembar->tenggat(), false)),
            'kembali' => $this->kembali(),
        ]);
    }
}
