<?php

namespace App\Filament\Resources\Wali;

use App\Enums\HubunganWali;
use App\Filament\Resources\Wali\Pages\CreateWali;
use App\Filament\Resources\Wali\Pages\EditWali;
use App\Filament\Resources\Wali\Pages\ListWali;
use App\Filament\Support\GrupNavigasi;
use App\Models\Wali;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Data wali santri. Satu wali bisa untuk beberapa santri (kakak-adik). */
class WaliResource extends Resource
{
    protected static ?string $model = Wali::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $slug = 'wali';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 31;

    public static function getNavigationLabel(): string
    {
        return 'Data '.istilah('wali');
    }

    public static function getModelLabel(): string
    {
        return mb_strtolower(istilah('wali'));
    }

    public static function getPluralModelLabel(): string
    {
        return 'Data '.istilah('wali');
    }

    public static function bolehRahasia(): bool
    {
        return auth()->user()?->can('santri.lihat_nik') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(istilah('wali'))->columns(2)->schema([
                TextInput::make('nama')->label('Nama')->required()->maxLength(150),
                Select::make('hubungan')->label('Hubungan')->options(HubunganWali::class)->required(),
                TextInput::make('phone')->label('No. HP')->tel()->maxLength(20)->helperText('Contoh: 0812xxxxxxx'),
                TextInput::make('email')->label('Email')->email()->maxLength(150),
                TextInput::make('nik')->label('NIK')->length(16)->helperText('Disimpan terenkripsi.')->visible(fn (): bool => self::bolehRahasia()),
                TextInput::make('pekerjaan')->label('Pekerjaan')->maxLength(100),
                TextInput::make('pendidikan')->label('Pendidikan terakhir')->maxLength(20),
                Select::make('penghasilan_range')->label('Penghasilan per bulan')->options(Wali::PILIHAN_PENGHASILAN),
                Textarea::make('alamat')->label('Alamat')->rows(2)->maxLength(500)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('santri:id,nama,nis'))
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')->label('Nama')->searchable()->sortable(),
                TextColumn::make('hubungan')->label('Hubungan')->badge(),
                TextColumn::make('phone')->label('HP')->searchable()->placeholder('—'),
                TextColumn::make('santri.nama')->label(istilah('santri'))->listWithLineBreaks()->limitList(3)->placeholder('—'),
                TextColumn::make('pekerjaan')->label('Pekerjaan')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('hubungan')->label('Hubungan')->options(HubunganWali::class),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWali::route('/'),
            'create' => CreateWali::route('/tambah'),
            'edit' => EditWali::route('/{record}/ubah'),
        ];
    }
}
