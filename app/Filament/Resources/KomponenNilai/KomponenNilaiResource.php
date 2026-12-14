<?php

namespace App\Filament\Resources\KomponenNilai;

use App\Actions\Akademik\HapusKomponenNilai;
use App\Enums\KelompokMapel;
use App\Filament\Resources\KomponenNilai\Pages\CreateKomponenNilai;
use App\Filament\Resources\KomponenNilai\Pages\EditKomponenNilai;
use App\Filament\Resources\KomponenNilai\Pages\ListKomponenNilai;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\KomponenNilai;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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

/** Komponen nilai & bobot per unit (SPEC §6.3): harian, tugas, PTS, PAS, praktik, hafalan, dst. */
class KomponenNilaiResource extends Resource
{
    protected static ?string $model = KomponenNilai::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Komponen Nilai';

    protected static ?string $modelLabel = 'komponen nilai';

    protected static ?string $pluralModelLabel = 'Komponen Nilai';

    protected static ?string $slug = 'komponen-nilai';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 19;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Komponen')->columns(2)->schema([
                Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required()->disabledOn('edit'),
                TextInput::make('kode')->label('Kode')->required()->maxLength(20)->alphaDash()->helperText('Mis. harian, pts, pas, hafalan.'),
                TextInput::make('nama')->label('Nama')->required()->maxLength(60),
                TextInput::make('nama_arab')->label('Nama Arab')->maxLength(60)->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar', 'class' => 'nq-arab-besar']),
                TextInput::make('bobot')->label('Bobot (%)')->numeric()->minValue(0)->maxValue(100)->required()
                    ->helperText('Nilai akhir = rata-rata berbobot komponen yang berlaku untuk mapel.'),
                TextInput::make('urutan')->label('Urutan kolom')->numeric()->minValue(0)->maxValue(99)->default(0),
                CheckboxList::make('berlaku_untuk')->label('Berlaku untuk kelompok mapel')->options(KelompokMapel::class)->columns(2)
                    ->helperText('Kosongkan = berlaku untuk semua kelompok.'),
                Toggle::make('is_aktif')->label('Aktif')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('urutan')
            ->columns([
                TextColumn::make('unit.nama')->label('Unit')->sortable(),
                TextColumn::make('kode')->label('Kode')->fontFamily('mono'),
                TextColumn::make('nama')->label('Nama')->searchable(),
                TextColumn::make('nama_arab')->label('Arab')->placeholder('—')->extraAttributes(['dir' => 'rtl', 'lang' => 'ar', 'class' => 'nq-arab']),
                TextColumn::make('bobot')->label('Bobot')->suffix('%')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('berlaku_untuk')->label('Berlaku')->badge()->placeholder('Semua'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('hapus')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Komponen yang sudah berisi nilai tidak bisa dihapus — nonaktifkan saja.')
                    ->visible(fn (KomponenNilai $record): bool => auth()->user()?->can('delete', $record) ?? false)
                    ->action(fn (KomponenNilai $record) => Aksi::jalankanAtauBeritahu(app(HapusKomponenNilai::class), ['komponen_nilai_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKomponenNilai::route('/'),
            'create' => CreateKomponenNilai::route('/tambah'),
            'edit' => EditKomponenNilai::route('/{record}/ubah'),
        ];
    }
}
