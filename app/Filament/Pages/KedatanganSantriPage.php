<?php

namespace App\Filament\Pages;

use App\Actions\Absensi\CatatKedatanganSantri;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\KalenderEvent;
use App\Queries\KedatanganLibur;
use App\Support\AksesUnit;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Kedatangan santri setelah libur pulang (SPEC §6.4): datang tepat, terlambat, belum datang.
 * Tercatat otomatis dari kiosk/RFID mode kedatangan atau manual oleh petugas.
 */
class KedatanganSantriPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Kedatangan Santri';

    protected static ?string $title = 'Kedatangan setelah Libur';

    protected static ?string $slug = 'kedatangan';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.kehadiran.kedatangan';

    #[Url(as: 'libur')]
    public ?int $liburId = null;

    #[Url(as: 'kelas')]
    public ?int $kelasId = null;

    #[Url(as: 'tampil')]
    public string $tampil = 'belum';

    public string $cari = '';

    public static function getNavigationLabel(): string
    {
        return 'Kedatangan '.istilah('santri');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('kedatangan.view') ?? false;
    }

    public function mount(): void
    {
        if ($this->liburId === null) {
            $libur = app(KedatanganLibur::class)->liburAktif($this->unitPengguna())
                ?? app(KedatanganLibur::class)->daftar($this->unitPengguna())->first();
            $this->liburId = $libur?->id;
        }
    }

    private function unitPengguna(): ?int
    {
        $ids = AksesUnit::ids(Aksi::actor());

        return $ids !== null && count($ids) === 1 ? (int) $ids[0] : null;
    }

    public function catat(int $santriId): void
    {
        abort_unless(auth()->user()?->can('kedatangan.catat') ?? false, 403);

        if ($this->liburId === null) {
            return;
        }

        Aksi::jalankanAtauBeritahu(app(CatatKedatanganSantri::class), ['santri_id' => $santriId, 'kalender_event_id' => $this->liburId]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $q = app(KedatanganLibur::class);
        $daftar = $q->daftar($this->unitPengguna());
        $libur = $this->liburId === null ? null : $daftar->firstWhere('id', $this->liburId) ?? KalenderEvent::query()->withoutGlobalScope('unit')->find($this->liburId);
        $rekap = $libur === null ? null : $q->rekap($libur, null, $this->kelasId);

        $baris = collect($rekap['baris'] ?? [])
            ->filter(fn (array $b): bool => match ($this->tampil) {
                'belum' => $b['kedatangan'] === null,
                'terlambat' => $b['kedatangan']?->terlambat === true,
                'datang' => $b['kedatangan'] !== null,
                default => true,
            })
            ->filter(fn (array $b): bool => $this->cari === '' || str_contains(mb_strtolower($b['santri']->nama.' '.$b['santri']->nis), mb_strtolower($this->cari)))
            ->take(300)
            ->values();

        return [
            'daftarLibur' => $daftar,
            'libur' => $libur,
            'batas' => $libur === null ? null : $q->batas($libur),
            'rekap' => $rekap,
            'baris' => $baris,
            'kelas' => Pilihan::kelas(),
            'bolehCatat' => auth()->user()?->can('kedatangan.catat') ?? false,
        ];
    }
}
