<?php

namespace App\Filament\Resources\KartuRfid\Pages;

use App\Actions\Absensi\DaftarkanKartuRfid;
use App\Enums\JenisOrang;
use App\Enums\StatusSantri;
use App\Filament\Resources\KartuRfid\KartuRfidResource;
use App\Filament\Support\Aksi;
use App\Models\Pegawai;
use App\Models\Santri;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

class ListKartuRfid extends ListRecords
{
    protected static string $resource = KartuRfidResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('daftar')->label('Daftarkan kartu')->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => KartuRfidResource::bolehKelola())
                ->modalHeading('Daftarkan kartu RFID')
                ->schema([
                    TextInput::make('uid')->label('UID kartu')->required()->maxLength(64)->autofocus()
                        ->helperText('Tempel kartu ke pembaca USB saat kolom ini aktif, atau ketik UID heksadesimal.'),
                    Select::make('pemilik_type')->label('Jenis pemilik')->options(JenisOrang::class)->required()->default(JenisOrang::Santri->value)->live()
                        ->afterStateUpdated(fn (callable $set) => $set('pemilik_id', null)),
                    Select::make('pemilik_id')->label('Pemilik')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search, Get $get): array => self::cariPemilik(self::jenis($get('pemilik_type')), $search))
                        ->getOptionLabelUsing(fn (mixed $value, Get $get): ?string => self::labelOrang(self::jenis($get('pemilik_type')), (int) $value)),
                    DatePicker::make('diberikan_pada')->label('Tanggal diberikan')->default(now())->maxDate(now()),
                    TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                ])
                ->action(fn (array $data) => Aksi::jalankanAtauBeritahu(app(DaftarkanKartuRfid::class), Aksi::polos($data))),
        ];
    }

    private static function jenis(mixed $state): string
    {
        return $state instanceof JenisOrang ? $state->value : (string) $state;
    }

    public static function labelOrang(string $jenis, int $id): ?string
    {
        $orang = JenisOrang::tryFrom($jenis)?->cari($id);

        return match (true) {
            $orang instanceof Santri => $orang->nama,
            $orang instanceof Pegawai => $orang->nama(),
            default => null,
        };
    }

    /** @return array<int, string> */
    public static function cariPemilik(string $jenis, string $search): array
    {
        if ($jenis === JenisOrang::Pegawai->value) {
            return Pegawai::query()->with('user')->where('is_aktif', true)
                ->where(fn ($q) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"))->orWhere('niy', 'like', "%{$search}%"))
                ->limit(30)->get()->mapWithKeys(fn (Pegawai $p): array => [$p->id => $p->nama()])->all();
        }

        return Santri::query()->with('kelas')->where('status', StatusSantri::Aktif->value)
            ->where(fn ($q) => $q->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))
            ->orderBy('nama')->limit(30)->get()
            ->mapWithKeys(fn (Santri $s): array => [$s->id => "{$s->nis} — {$s->nama}".($s->kelas ? " ({$s->kelas->nama})" : '')])->all();
    }
}
