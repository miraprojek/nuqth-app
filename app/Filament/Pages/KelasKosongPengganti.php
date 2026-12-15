<?php

namespace App\Filament\Pages;

use App\Actions\Absensi\TugaskanPengganti;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Jadwal;
use App\Queries\HariEfektif;
use App\Queries\KelasKosong;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Pantau sesi hari ini: kelas kosong (jam mulai lewat, belum diabsen/jurnal) dan penugasan pengganti. */
class KelasKosongPengganti extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Kelas Kosong & Pengganti';

    protected static ?string $title = 'Kelas Kosong & Pengganti';

    protected static ?string $slug = 'kelas-kosong';

    protected static ?int $navigationSort = 13;

    protected string $view = 'filament.pages.kehadiran.kelas-kosong';

    #[Url]
    public ?string $tanggal = null;

    #[Url]
    public ?int $unit = null;

    #[Url]
    public bool $hanyaKosong = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // Pemantauan seluruh unit: staf berizin lihat santri seunit (bukan ustadz yang dibatasi per kelas).
        return $user !== null && $user->can('piket.view') && $user->can('santri.view') && ($user->can('jurnal.view') || $user->can('absensi.koreksi'));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = app(KelasKosong::class)->pada(Carbon::today())->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public function mount(): void
    {
        $this->tanggal ??= Carbon::today()->toDateString();
    }

    public function penggantiAction(): Action
    {
        return Action::make('pengganti')
            ->label(fn (array $arguments): string => ($arguments['ada'] ?? false) ? 'Ganti' : 'Tugaskan pengganti')
            ->icon(Heroicon::OutlinedUserPlus)
            ->size('sm')
            ->visible(fn (): bool => (auth()->user()?->can('piket.pengganti') ?? false) && $this->tanggal >= Carbon::today()->toDateString())
            ->modalHeading('Tugaskan ustadz pengganti')
            ->schema(fn (array $arguments): array => [
                Select::make('pegawai_pengganti_id')->label('Pengganti')->required()->searchable()
                    ->options(function () use ($arguments): array {
                        $pengampu = Jadwal::query()->with('mapelKelas')->find($arguments['jadwal'] ?? 0)?->mapelKelas?->pegawai_id;

                        return array_diff_key(Pilihan::pegawai(), [(int) $pengampu => true]);
                    }),
                TextInput::make('alasan')->label('Alasan')->required()->minLength(3)->maxLength(255)->default('Pengampu berhalangan'),
            ])
            ->action(fn (array $arguments, array $data) => Aksi::jalankanAtauBeritahu(app(TugaskanPengganti::class), [
                'jadwal_id' => $arguments['jadwal'] ?? null,
                'tanggal' => $this->tanggal,
                ...$data,
            ]));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $tanggal = Carbon::parse((string) $this->tanggal);
        $sesi = app(KelasKosong::class)->sesiPada($tanggal, $this->unit);
        $libur = $this->unit !== null ? app(HariEfektif::class)->alasanTidakEfektif($tanggal, $this->unit) : null;

        return [
            'sesi' => $this->hanyaKosong ? $sesi->where('status', KelasKosong::KOSONG)->values() : $sesi,
            'jumlahKosong' => $sesi->where('status', KelasKosong::KOSONG)->count(),
            'jumlahSesi' => $sesi->count(),
            'pilihanUnit' => Pilihan::unit(),
            'libur' => $libur,
        ];
    }
}
