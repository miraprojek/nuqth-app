<?php

namespace App\Filament\Resources\PerangkatAbsen\Pages;

use App\Actions\Absensi\BuatPerangkat;
use App\Enums\JenisPerangkat;
use App\Enums\ModePerangkat;
use App\Filament\Resources\PerangkatAbsen\PerangkatAbsenResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;

class ListPerangkatAbsen extends ListRecords
{
    protected static string $resource = PerangkatAbsenResource::class;

    /**
     * Rahasia yang baru dibuat; hanya hidup selama modal terbuka (tidak disimpan di DB dalam bentuk asli).
     *
     * @var array<string, string>
     */
    public array $rahasia = [];

    public string $namaRahasia = '';

    /** @param  array<string, mixed>  $data */
    public function tampilkanRahasia(string $nama, array $data): void
    {
        $this->namaRahasia = $nama;
        $this->rahasia = array_map('strval', array_intersect_key($data, array_flip(['token', 'url_aktivasi'])));
        $this->replaceMountedAction('rahasia');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tambah')->label('Tambah perangkat')->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => PerangkatAbsenResource::bolehKelola())
                ->modalHeading('Tambah perangkat absen')
                ->schema([
                    TextInput::make('nama')->label('Nama')->placeholder('mis. Kiosk gerbang putra')->required()->maxLength(100),
                    Select::make('jenis')->label('Jenis')->options(JenisPerangkat::class)->required()->default(JenisPerangkat::Kiosk->value),
                    Select::make('mode')->label('Mode')->options(ModePerangkat::class)->required()->default(ModePerangkat::Harian->value)
                        ->helperText('Harian: santri hadir · Kedatangan: santri kembali dari libur · Pegawai: masuk/pulang.'),
                    Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit'),
                    TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                ])
                ->action(function (array $data): void {
                    $hasil = Aksi::jalankanAtauBeritahu(app(BuatPerangkat::class), Aksi::polos($data));
                    if ($hasil !== null && is_array($hasil->data)) {
                        $this->tampilkanRahasia((string) $data['nama'], $hasil->data);
                    }
                }),
        ];
    }

    public function rahasiaAction(): Action
    {
        return Action::make('rahasia')
            ->modalHeading(fn (): string => 'Kredensial '.$this->namaRahasia)
            ->modalDescription('Salin sekarang. Kredensial ini hanya tampil sekali dan tidak bisa dilihat lagi.')
            ->modalContent(fn () => view('filament.perangkat.rahasia', ['rahasia' => $this->rahasia]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Sudah saya salin')
            ->after(fn () => $this->rahasia = [])
            ->action(fn () => $this->rahasia = []);
    }

    /** Menutup modal kredensial (tombol batal/klik luar) juga menghapus rahasia dari state Livewire. */
    #[Exposed]
    public function unmountAction(bool|string|null $cancelParentActions = null): void
    {
        parent::unmountAction($cancelParentActions);

        if ($this->mountedActions === []) {
            $this->rahasia = [];
        }
    }
}
