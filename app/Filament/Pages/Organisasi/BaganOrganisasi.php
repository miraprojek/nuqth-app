<?php

namespace App\Filament\Pages\Organisasi;

use App\Enums\StatusMasaKhidmat;
use App\Filament\Resources\PenugasanPengurus\PenugasanPengurusResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\MasaKhidmat;
use App\Models\StrukturOrganisasi;
use App\Queries\Organisasi\BaganOrganisasi as Bagan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Bagan pengurus per masa khidmat dengan tupoksi tiap jabatan (Tahap 12G-1, D-221). Terbuka untuk semua staf. */
class BaganOrganisasi extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShare;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Bagan Organisasi';

    protected static ?string $title = 'Bagan Organisasi';

    protected static ?string $slug = 'organisasi/bagan';

    protected static ?int $navigationSort = 52;

    protected string $view = 'filament.pages.organisasi.bagan';

    #[Url(as: 'masa')]
    public ?int $masaId = null;

    public static function canAccess(): bool
    {
        return Aksi::bisa('organisasi.view');
    }

    /** Tanpa pilihan (atau masa unit lain): masa aktif tingkat pondok, lalu unit. */
    private function masa(): ?MasaKhidmat
    {
        return ($this->masaId === null ? null : MasaKhidmat::query()->with('unit')->find($this->masaId))
            ?? MasaKhidmat::query()->with('unit')->orderByRaw('status = ? desc', [StatusMasaKhidmat::Aktif->value])->orderByRaw('unit_id is null desc')->orderByDesc('mulai_at')->first();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ekspor')->label('Ekspor Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn (): bool => Aksi::bisa('organisasi.tugaskan') && $this->masa() !== null)
                ->url(fn (): string => route('filament.admin.organisasi.pengurus', ['masa' => (int) $this->masa()?->id])),
            Action::make('penugasan')->label('Kelola penugasan')->icon(Heroicon::OutlinedIdentification)
                ->visible(fn (): bool => Aksi::bisa('organisasi.tugaskan'))->url(PenugasanPengurusResource::getUrl()),
        ];
    }

    public function tupoksiAction(): Action
    {
        $jabatan = fn (array $arguments): StrukturOrganisasi => StrukturOrganisasi::query()->withTrashed()->with(['divisi', 'atasan'])->findOrFail($arguments['id'] ?? 0);

        return Action::make('tupoksi')->slideOver()->modalWidth('lg')
            ->modalHeading(fn (array $arguments): string => $jabatan($arguments)->jabatan)
            ->modalDescription(fn (array $arguments): ?string => $jabatan($arguments)->divisi?->nama)
            ->modalContent(fn (array $arguments) => view('filament.pages.organisasi.tupoksi', ['j' => $jabatan($arguments)]))
            ->modalSubmitAction(false)->modalCancelActionLabel('Tutup');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $masa = $this->masa();
        $bagan = $masa === null ? collect() : app(Bagan::class)->untuk($masa);

        return [
            'masa' => $masa, 'bagan' => $bagan, 'pilihan' => PenugasanPengurusResource::pilihanMasa(),
            'terisi' => $bagan->sum('terisi'), 'formasi' => $bagan->sum('formasi'),
        ];
    }
}
