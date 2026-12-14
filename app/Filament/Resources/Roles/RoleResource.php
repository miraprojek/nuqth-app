<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Support\GrupNavigasi;
use App\Support\Peran;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Spatie\Permission\Models\Role;
use UnitEnum;

/**
 * Peran & Izin (SPEC §5): label peran (dari pengaturan) dan izin `modul.aksi` per peran.
 */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Peran & Izin';

    protected static ?string $modelLabel = 'peran';

    protected static ?string $pluralModelLabel = 'Peran & Izin';

    protected static ?string $slug = 'peran-izin';

    protected static ?int $navigationSort = 50;

    public static function form(Schema $schema): Schema
    {
        $bagianIzin = collect(Peran::modul())
            ->map(fn (array $modul, string $kunci): Section => Section::make($modul['label'])
                ->compact()
                ->schema([
                    CheckboxList::make("izin.{$kunci}")
                        ->hiddenLabel()
                        ->options(collect($modul['aksi'])->mapWithKeys(fn (string $label, string $aksi): array => ["{$kunci}.{$aksi}" => $label])->all())
                        ->columns(['default' => 1, 'sm' => 2, 'xl' => 3])
                        ->bulkToggleable()
                        ->disabled(fn (?Role $record): bool => $record?->name === Peran::SUPER_ADMIN),
                ]))
            ->values()
            ->all();

        return $schema->components([
            Section::make('Peran')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Kode peran')
                        ->helperText('Huruf kecil dan garis bawah, mis. koordinator_tahfidz. Tidak bisa diubah.')
                        ->required()
                        ->regex('/^[a-z][a-z0-9_]*$/')
                        ->maxLength(50)
                        ->disabledOn('edit'),
                    TextInput::make('label')
                        ->label('Nama tampilan')
                        ->helperText(fn (?Role $record): ?string => $record !== null && Peran::isBawaan($record->name)
                            ? 'Kosongkan untuk memakai nama bawaan: '.Peran::label($record->name)
                            : null)
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->maxLength(50),
                ]),
            Section::make('Izin')
                ->description(fn (?Role $record): string => $record?->name === Peran::SUPER_ADMIN
                    ? 'Super Admin selalu memegang semua izin.'
                    : 'Centang izin yang dimiliki peran ini.')
                ->schema($bagianIzin),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('label')
                    ->label('Peran')
                    ->state(fn (Role $record): string => Peran::label($record->name)),
                TextColumn::make('name')->label('Kode')->color('gray'),
                IconColumn::make('istimewa')
                    ->label('Istimewa')
                    ->state(fn (Role $record): bool => Peran::istimewa($record->name))
                    ->boolean()
                    ->tooltip('Peran istimewa hanya dapat diberikan pemegang izin "Berikan/cabut peran istimewa".'),
                TextColumn::make('permissions_count')->label('Jumlah izin')->counts('permissions'),
                TextColumn::make('users_count')->label('Jumlah akun')->counts('users'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/tambah'),
            'edit' => EditRole::route('/{record}/ubah'),
        ];
    }

    /**
     * ['izin' => ['unit' => ['unit.view'], ...]] → ['unit.view', ...]
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function izinDariForm(array $data): array
    {
        return collect((array) ($data['izin'] ?? []))->flatten()->filter(fn (mixed $v): bool => is_string($v))->values()->all();
    }
}
