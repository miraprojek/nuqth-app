<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\AturUjianTulis;
use App\Actions\Ujian\TempatkanPeserta;
use App\Actions\Ujian\TukarKursi;
use App\Enums\ModaUjian;
use App\Enums\PolaKursi;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Models\UjianEventPeserta;
use App\Support\Ujian\TataTulis;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Denah kursi event (Tahap 12C-2, D-151): Smart Seating pisah L/P dengan pola, dan tukar kursi dengan dua klik.
 */
class KursiEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.kursi';

    protected static ?string $navigationLabel = 'Kursi';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static function modaHalaman(): array
    {
        return [ModaUjian::Tulis, ModaUjian::Campuran, ModaUjian::Cbt];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tempatkan')->label('Tempatkan otomatis')->icon(Heroicon::OutlinedSparkles)->visible(fn (): bool => $this->terbuka())
                ->modalDescription(fn (): string => 'Pola: '.PolaKursi::from(TataTulis::atur($this->event())['pola_kursi'])->getLabel().'. '
                    .($this->event()->pisah_jk ? 'Ruang tanpa tanda L/P dibagi otomatis.' : 'Ruang bertanda L/P hanya diisi jenis kelamin itu.'))
                ->schema([Toggle::make('ulang')->label('Susun ulang semua kursi')->helperText('Mati = hanya peserta yang belum berkursi.')])
                ->action(fn (array $data) => $this->kerjakan(app(TempatkanPeserta::class), ['ulang' => (bool) ($data['ulang'] ?? false)])),
            Action::make('pola')->label('Pola kursi')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')->visible(fn (): bool => $this->bisaSusun())
                ->fillForm(fn (): array => ['pola_kursi' => TataTulis::atur($this->event())['pola_kursi']])
                ->schema([Select::make('pola_kursi')->label('Pola')->options(PolaKursi::class)->required()
                    ->helperText('Silang tingkat/kelas: tetangga kiri dan depan diusahakan dari tingkat/kelas berbeda.')])
                ->action(function (array $data): void {
                    $atur = TataTulis::atur($this->event());
                    $this->kerjakan(app(AturUjianTulis::class), [...$atur, 'pola_kursi' => Aksi::polos($data)['pola_kursi']]);
                }),
        ];
    }

    /** Dipanggil denah: pindahkan/tukar peserta ke kursi tujuan. */
    public function tukar(int $peserta, int $ruang, int $kursi): void
    {
        if ($this->bisaSusun()) {
            Aksi::jalankanAtauBeritahu(app(TukarKursi::class), ['ujian_event_id' => $this->event()->id, 'peserta_id' => $peserta, 'ruang_id' => $ruang, 'kursi' => $kursi]);
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $event = $this->event();
        $peserta = $event->peserta()->with(['santri:id,nama,jk', 'kelas:id,nama,tingkat'])->get();

        return [
            'event' => $event,
            'ruang' => $event->ruang()->with('ruang')->get(),
            'duduk' => $peserta->whereNotNull('ruang_id')->groupBy('ruang_id')->map(fn ($g) => $g->keyBy('kursi')),
            'belum' => $peserta->whereNull('ruang_id')->sortBy(fn (UjianEventPeserta $p): string => "{$p->kelas->nama}|{$p->no_peserta}")->values(),
            'bisaSusun' => $this->bisaSusun(),
        ];
    }
}
