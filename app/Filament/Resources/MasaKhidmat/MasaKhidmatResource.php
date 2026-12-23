<?php

namespace App\Filament\Resources\MasaKhidmat;

use App\Actions\Organisasi\AktifkanMasaKhidmat;
use App\Actions\Organisasi\SimpanMasaKhidmat;
use App\Enums\StatusMasaKhidmat;
use App\Filament\Pages\Organisasi\BaganOrganisasi;
use App\Filament\Resources\MasaKhidmat\Pages\ManageMasaKhidmat;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\MasaKhidmat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Masa khidmat pengurus: satu aktif per unit atau pondok (Tahap 12G-1, D-220). */
class MasaKhidmatResource extends Resource
{
    protected static ?string $model = MasaKhidmat::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Masa Khidmat';

    protected static ?string $modelLabel = 'masa khidmat';

    protected static ?string $pluralModelLabel = 'Masa Khidmat';

    protected static ?string $slug = 'organisasi/masa-khidmat';

    protected static ?int $navigationSort = 56;

    public static function table(Table $table): Table
    {
        $isian = fn (): array => [
            TextInput::make('nama')->label('Nama')->required()->maxLength(100)->placeholder('mis. 2026/2027'),
            Grid::make(2)->schema([
                DatePicker::make('mulai_at')->label('Mulai')->native(false)->displayFormat('d/m/Y')->format('Y-m-d')->required(),
                DatePicker::make('selesai_at')->label('Selesai')->native(false)->displayFormat('d/m/Y')->format('Y-m-d')->required()->after('mulai_at'),
            ]),
        ];

        return $table
            ->defaultSort('mulai_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('unit')->withCount(['penugasan' => fn (Builder $q) => $q->where('status', 'aktif')]))
            ->emptyStateIcon(Heroicon::OutlinedCalendarDateRange)
            ->emptyStateHeading('Belum ada masa khidmat')
            ->emptyStateDescription('Buat masa khidmat, tugaskan pengurusnya, lalu aktifkan.')
            ->columns([
                TextColumn::make('nama')->label('Masa khidmat')->searchable()->weight('bold'),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Pondok'),
                TextColumn::make('rentang')->label('Rentang')->state(fn (MasaKhidmat $record): string => $record->rentang())->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('penugasan_count')->label('Penugasan')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Masa khidmat baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('organisasi.kelola'))
                    ->schema(fn (): array => [...$isian(), Pilihan::penerbit()])->modalWidth('lg')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanMasaKhidmat::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('bagan')->label('Bagan')->icon(Heroicon::OutlinedShare)->color('gray')->url(fn (MasaKhidmat $record): string => BaganOrganisasi::getUrl(['masa' => $record->id])),
                Action::make('aktifkan')->label('Aktifkan')->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (MasaKhidmat $record): bool => $record->status !== StatusMasaKhidmat::Aktif && Aksi::bisaDiUnit('organisasi.kelola', $record->unit_id))
                    ->requiresConfirmation()->modalDescription('Masa khidmat yang sedang aktif di unit ini akan ditutup dan penugasannya tidak bisa diubah lagi.')
                    ->action(fn (MasaKhidmat $record) => Aksi::jalankanAtauBeritahu(app(AktifkanMasaKhidmat::class), ['masa_khidmat_id' => $record->id])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (MasaKhidmat $record): bool => $record->status !== StatusMasaKhidmat::Selesai && Aksi::bisaDiUnit('organisasi.kelola', $record->unit_id))
                    ->fillForm(fn (MasaKhidmat $record): array => ['nama' => $record->nama, 'mulai_at' => $record->mulai_at->toDateString(), 'selesai_at' => $record->selesai_at?->toDateString()])
                    ->schema($isian)->modalWidth('lg')
                    ->action(fn (array $data, MasaKhidmat $record) => Aksi::modal(app(SimpanMasaKhidmat::class), [...Aksi::polos($data), 'masa_khidmat_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMasaKhidmat::route('/')];
    }
}
