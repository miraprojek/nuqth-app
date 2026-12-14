<?php

namespace App\Filament\Resources\JamPelajaran;

use App\Actions\Akademik\HapusJamPelajaran;
use App\Enums\ProfilJam;
use App\Filament\Resources\JamPelajaran\Pages\CreateJamPelajaran;
use App\Filament\Resources\JamPelajaran\Pages\EditJamPelajaran;
use App\Filament\Resources\JamPelajaran\Pages\ListJamPelajaran;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\JamPelajaran;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Jam pelajaran per unit & profil (pagi/sore/malam). Dasar slot jadwal & deteksi bentrok. */
class JamPelajaranResource extends Resource
{
    protected static ?string $model = JamPelajaran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Jam Pelajaran';

    protected static ?string $modelLabel = 'jam pelajaran';

    protected static ?string $pluralModelLabel = 'Jam Pelajaran';

    protected static ?string $slug = 'jam-pelajaran';

    protected static ?int $navigationSort = 44;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Jam pelajaran')->columns(2)->schema([
                Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required()->disabledOn('edit'),
                Select::make('profil')->label('Profil')->options(ProfilJam::class)->default(ProfilJam::Pagi->value)->required()->disabledOn('edit'),
                TextInput::make('urutan')->label('Jam ke-')->numeric()->minValue(1)->maxValue(30)->required(),
                Toggle::make('is_istirahat')->label('Istirahat')->inline(false),
                TimePicker::make('mulai')->label('Mulai')->seconds(false)->format('H:i')->required(),
                TimePicker::make('selesai')->label('Selesai')->seconds(false)->format('H:i')->required()->after('mulai'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn ($query) => $query->orderBy('unit_id')->orderBy('profil')->orderBy('urutan'))
            ->columns([
                TextColumn::make('unit.nama')->label('Unit'),
                TextColumn::make('profil')->label('Profil')->badge(),
                TextColumn::make('urutan')->label('Jam ke-'),
                TextColumn::make('mulai')->label('Mulai')->time('H.i'),
                TextColumn::make('selesai')->label('Selesai')->time('H.i'),
                IconColumn::make('is_istirahat')->label('Istirahat')->boolean(),
            ])
            ->filters([
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                SelectFilter::make('profil')->label('Profil')->options(ProfilJam::class),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('hapus')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (JamPelajaran $record): bool => auth()->user()?->can('delete', $record) ?? false)
                    ->action(fn (JamPelajaran $record) => Aksi::jalankanAtauBeritahu(app(HapusJamPelajaran::class), ['jam_pelajaran_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJamPelajaran::route('/'),
            'create' => CreateJamPelajaran::route('/tambah'),
            'edit' => EditJamPelajaran::route('/{record}/ubah'),
        ];
    }
}
