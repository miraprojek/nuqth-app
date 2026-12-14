<?php

namespace App\Filament\Resources\Users;

use App\Actions\Akun\MasukSebagai;
use App\Actions\Akun\Reset2faAkun;
use App\Actions\Akun\ResetSandiAkun;
use App\Actions\Akun\UbahStatusAkun;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Unit;
use App\Models\User;
use App\Support\AksesAkun;
use App\Support\AksesUnit;
use App\Support\PengalihSesi;
use App\Support\Peran;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;
use UnitEnum;

/**
 * Pengguna & Akun (SPEC §6.1): CRUD akun, peran, status, reset sandi, login-as.
 * Impor Excel menyusul di Pusat Impor (Fase 2).
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Pengguna & Akun';

    protected static ?string $modelLabel = 'akun';

    protected static ?string $pluralModelLabel = 'Pengguna & Akun';

    protected static ?string $slug = 'pengguna';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 40;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['roles', 'units']);
        $ids = AksesUnit::idsTerbatasSaatIni();

        if ($ids !== null) {
            $query->whereHas('units', fn (Builder $query) => $query->whereIn('units.id', $ids));
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Data akun')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nama lengkap')->required()->maxLength(150),
                    TextInput::make('email')->label('Email')->email()->required()->maxLength(150),
                    TextInput::make('phone')
                        ->label('Nomor HP/WA')
                        ->tel()
                        ->helperText('Boleh ditulis 0812…, disimpan sebagai 62812….')
                        ->maxLength(20),
                    Toggle::make('wajib_ganti_sandi')
                        ->label('Wajib ganti sandi saat pertama masuk')
                        ->default(true)
                        ->visibleOn('create'),
                    TextInput::make('password')
                        ->label('Kata sandi awal')
                        ->password()
                        ->revealable()
                        ->required()
                        ->rule(Password::defaults())
                        ->confirmed()
                        ->visibleOn('create'),
                    TextInput::make('password_confirmation')
                        ->label('Ulangi kata sandi')
                        ->password()
                        ->required()
                        ->dehydrated(false)
                        ->visibleOn('create'),
                ]),
            Section::make('Peran & unit')
                ->description('Peran menentukan menu dan izin. Unit menentukan data unit mana yang boleh diakses.')
                ->schema([
                    CheckboxList::make('roles')
                        ->label('Peran')
                        ->options(fn (): array => self::opsiPeran())
                        ->columns(['default' => 1, 'sm' => 2, 'xl' => 3])
                        ->required()
                        ->disabled(fn (?User $record): bool => $record !== null && $record->is(auth()->user())),
                    Select::make('units')
                        ->label('Unit')
                        ->multiple()
                        ->options(fn (): array => Unit::query()->orderBy('kode')->pluck('nama', 'id')->all())
                        ->helperText('Super Admin, Mudir, dan Bendahara mengakses semua unit tanpa perlu dipilih.'),
                ]),
        ]);
    }

    /**
     * Peran yang boleh diberikan user yang sedang login.
     *
     * @return array<string, string>
     */
    public static function opsiPeran(): array
    {
        $actor = Aksi::actor();

        return Role::query()
            ->orderBy('id')
            ->pluck('name')
            ->filter(fn (string $role): bool => AksesAkun::bolehBeriPeran($actor, $role))
            ->mapWithKeys(fn (string $role): array => [$role => Peran::label($role)])
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable()->toggleable(),
                TextColumn::make('roles.name')
                    ->label('Peran')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Peran::label($state)),
                TextColumn::make('units.kode')->label('Unit')->badge()->color('gray')->placeholder('—'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === User::STATUS_AKTIF ? 'Aktif' : 'Nonaktif')
                    ->color(fn (string $state): string => $state === User::STATUS_AKTIF ? 'success' : 'gray'),
                IconColumn::make('app_authentication_secret')
                    ->label('2 langkah')
                    ->state(fn (User $record): bool => $record->hasAppAuthentication())
                    ->boolean(),
                TextColumn::make('last_login_at')->label('Terakhir masuk')->since()->placeholder('Belum pernah')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->label('Peran')
                    ->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Role $record): string => Peran::label($record->name)),
                SelectFilter::make('units')
                    ->label('Unit')
                    ->relationship('units', 'nama'),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([User::STATUS_AKTIF => 'Aktif', User::STATUS_NONAKTIF => 'Nonaktif']),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('resetSandi')
                        ->label('Reset kata sandi')
                        ->icon(Heroicon::OutlinedKey)
                        ->visible(fn (User $record): bool => self::boleh('akun.reset_sandi', $record))
                        ->modalDescription('Tetapkan sandi sementara. Pemilik akun wajib menggantinya saat masuk, dan semua sesinya diakhiri.')
                        ->schema([
                            TextInput::make('password')->label('Sandi sementara')->password()->revealable()->required()->rule(Password::defaults())->confirmed(),
                            TextInput::make('password_confirmation')->label('Ulangi sandi')->password()->required(),
                        ])
                        ->action(fn (User $record, array $data) => Aksi::jalankanAtauBeritahu(app(ResetSandiAkun::class), [
                            'user_id' => $record->id,
                            'password' => $data['password'],
                            'password_confirmation' => $data['password_confirmation'],
                        ])),
                    Action::make('reset2fa')
                        ->label('Reset verifikasi dua langkah')
                        ->icon(Heroicon::OutlinedDevicePhoneMobile)
                        ->requiresConfirmation()
                        ->modalDescription('Pakai bila pemilik akun kehilangan HP. Ia akan diminta memasang ulang saat masuk.')
                        ->visible(fn (User $record): bool => $record->hasAppAuthentication() && self::boleh('akun.reset_2fa', $record))
                        ->action(fn (User $record) => Aksi::jalankanAtauBeritahu(app(Reset2faAkun::class), ['user_id' => $record->id])),
                    Action::make('nonaktifkan')
                        ->label('Nonaktifkan')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Akun tidak bisa masuk lagi dan sesinya diakhiri. Data tidak dihapus.')
                        ->visible(fn (User $record): bool => $record->isActive() && self::boleh('akun.status', $record))
                        ->action(fn (User $record) => Aksi::jalankanAtauBeritahu(app(UbahStatusAkun::class), ['user_id' => $record->id, 'status' => User::STATUS_NONAKTIF])),
                    Action::make('aktifkan')
                        ->label('Aktifkan')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (User $record): bool => ! $record->isActive() && self::boleh('akun.status', $record))
                        ->action(fn (User $record) => Aksi::jalankanAtauBeritahu(app(UbahStatusAkun::class), ['user_id' => $record->id, 'status' => User::STATUS_AKTIF])),
                    Action::make('masukSebagai')
                        ->label('Masuk sebagai')
                        ->icon(Heroicon::OutlinedArrowRightEndOnRectangle)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription('Anda akan melihat aplikasi persis seperti pengguna ini. Tindakan ini tercatat di Riwayat Aktivitas.')
                        ->visible(fn (User $record): bool => self::boleh('akun.login_as', $record) && ! $record->isSuperAdmin() && $record->isActive())
                        ->action(function (User $record): void {
                            /** @var User $admin */
                            $admin = auth()->user();

                            if (Aksi::jalankanAtauBeritahu(app(MasukSebagai::class), ['user_id' => $record->id]) === null) {
                                return;
                            }

                            PengalihSesi::masukSebagai($admin, $record);
                            redirect('/admin');
                        }),
                ]),
            ]);
    }

    /** Izin ada, akun target boleh dikelola, dan bukan akun sendiri. */
    private static function boleh(string $izin, User $record): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || $user->is($record) || ! $user->can($izin)) {
            return false;
        }

        return AksesAkun::bolehKelola(Aksi::actor(), $record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/tambah'),
            'edit' => EditUser::route('/{record}/ubah'),
        ];
    }
}
