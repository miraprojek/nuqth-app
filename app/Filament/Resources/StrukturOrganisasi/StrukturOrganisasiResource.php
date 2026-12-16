<?php

namespace App\Filament\Resources\StrukturOrganisasi;

use App\Actions\Mutu\SimpanStrukturOrganisasi;
use App\Filament\Resources\StrukturOrganisasi\Pages\ManageStrukturOrganisasi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\StrukturOrganisasi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Struktur organisasi pondok & unit: jabatan, pejabat, atasan, SK (SPEC §6.9 Administrasi Pondok). */
class StrukturOrganisasiResource extends Resource
{
    protected static ?string $model = StrukturOrganisasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Struktur Organisasi';

    protected static ?string $modelLabel = 'jabatan';

    protected static ?string $pluralModelLabel = 'Struktur Organisasi';

    protected static ?string $slug = 'mutu/struktur';

    protected static ?int $navigationSort = 64;

    /** @return array<int, Component> */
    private static function isian(?int $kecuali = null): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('jabatan')->label('Jabatan')->required()->maxLength(150),
            Select::make('atasan_id')->label('Atasan langsung')->searchable()
                ->options(fn (): array => StrukturOrganisasi::query()->when($kecuali !== null, fn ($q) => $q->whereKeyNot($kecuali))->orderBy('urutan')->pluck('jabatan', 'id')->all()),
            Pilihan::pengguna('user_id', 'Pejabat (akun)'),
            TextInput::make('nama_pejabat')->label('atau Nama pejabat (tanpa akun)')->maxLength(150),
            TextInput::make('nomor_sk')->label('Nomor SK')->maxLength(100),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan / pondok'),
            DatePicker::make('mulai')->label('Mulai menjabat')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('selesai')->label('Selesai')->native(false)->displayFormat('d/m/Y'),
            TextInput::make('urutan')->label('Urutan tampil')->numeric()->integer()->minValue(0)->default(0),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $d = Aksi::polos($data);
        foreach (['mulai', 'selesai'] as $k) {
            if (isset($d[$k])) {
                $d[$k] = substr((string) $d[$k], 0, 10);
            }
        }

        return $d;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('urutan')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'atasan', 'unit']))
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->emptyStateHeading('Struktur organisasi belum diisi')
            ->columns([
                TextColumn::make('jabatan')->label('Jabatan')->searchable()->weight('bold'),
                TextColumn::make('pejabat')->label('Pejabat')->state(fn (StrukturOrganisasi $record): string => $record->user->name ?? $record->nama_pejabat ?? '—'),
                TextColumn::make('atasan.jabatan')->label('Atasan')->placeholder('—'),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Yayasan / pondok'),
                TextColumn::make('nomor_sk')->label('SK')->placeholder('—')->toggleable(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Jabatan baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('mutu.kelola'))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanStrukturOrganisasi::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (): bool => Aksi::bisa('mutu.kelola'))
                    ->fillForm(fn (StrukturOrganisasi $record): array => ['jabatan' => $record->jabatan, 'atasan_id' => $record->atasan_id, 'user_id' => $record->user_id,
                        'nama_pejabat' => $record->nama_pejabat, 'nomor_sk' => $record->nomor_sk, 'unit_id' => $record->unit_id,
                        'mulai' => $record->mulai?->toDateString(), 'selesai' => $record->selesai?->toDateString(), 'urutan' => $record->urutan])
                    ->schema(fn (StrukturOrganisasi $record): array => self::isian($record->id))->modalWidth('3xl')
                    ->action(fn (array $data, StrukturOrganisasi $record) => Aksi::modal(app(SimpanStrukturOrganisasi::class), [...self::input($data), 'struktur_organisasi_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStrukturOrganisasi::route('/')];
    }
}
