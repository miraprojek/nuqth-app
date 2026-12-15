<?php

namespace App\Filament\Resources\PesanLaporan;

use App\Actions\Komunikasi\Pesan\ModerasiPesan;
use App\Enums\StatusLayanan;
use App\Filament\Resources\PesanLaporan\Pages\ManagePesanLaporan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\PesanLaporan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Moderasi pesan: laporan dari pengguna → sembunyikan pesan atau abaikan laporan (tidak ada hapus permanen). */
class PesanLaporanResource extends Resource
{
    protected static ?string $model = PesanLaporan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Moderasi Pesan';

    protected static ?string $modelLabel = 'laporan pesan';

    protected static ?string $pluralModelLabel = 'Moderasi Pesan';

    protected static ?string $slug = 'sistem/moderasi-pesan';

    protected static ?int $navigationSort = 33;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('pesan.moderasi');
    }

    public static function getNavigationBadge(): ?string
    {
        if (! Aksi::bisa('pesan.moderasi')) {
            return null;
        }
        $n = PesanLaporan::query()->where('status', StatusLayanan::Baru->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    private static function putuskan(string $aksi, string $label, Heroicon $ikon, string $warna): Action
    {
        return Action::make($aksi)->label($label)->icon($ikon)->color($warna)
            ->visible(fn (PesanLaporan $r): bool => $r->status === StatusLayanan::Baru)
            ->schema([TextInput::make('catatan')->label('Catatan')->maxLength(255)])
            ->action(fn (array $data, PesanLaporan $r) => Aksi::modal(app(ModerasiPesan::class), ['pesan_laporan_id' => $r->id, 'aksi' => $aksi, 'catatan' => $data['catatan'] ?? null]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pesan.pengirim', 'pelapor']))
            ->emptyStateIcon(Heroicon::OutlinedFlag)
            ->emptyStateHeading('Tidak ada laporan pesan')
            ->columns([
                TextColumn::make('pesan.isi')->label('Pesan dilaporkan')->wrap()->limit(160)
                    ->description(fn (PesanLaporan $r): string => 'Dari '.($r->pesan->pengirim->name ?? '—')),
                TextColumn::make('alasan')->label('Alasan')->wrap(),
                TextColumn::make('pelapor.name')->label('Pelapor'),
                TextColumn::make('created_at')->label('Masuk')->since(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options([StatusLayanan::Baru->value => 'Baru', StatusLayanan::Ditindak->value => 'Ditindak', StatusLayanan::Diabaikan->value => 'Diabaikan'])
                ->default(StatusLayanan::Baru->value)])
            ->recordActions([
                self::putuskan('sembunyikan', 'Sembunyikan pesan', Heroicon::OutlinedEyeSlash, 'danger'),
                self::putuskan('abaikan', 'Abaikan', Heroicon::OutlinedCheck, 'gray'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePesanLaporan::route('/')];
    }
}
