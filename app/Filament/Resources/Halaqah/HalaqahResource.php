<?php

namespace App\Filament\Resources\Halaqah;

use App\Actions\Tahfidz\AturAnggotaHalaqah;
use App\Actions\Tahfidz\BuatHalaqah;
use App\Actions\Tahfidz\UbahHalaqah;
use App\Enums\JenisHalaqah;
use App\Filament\Resources\Halaqah\Pages\ManageHalaqah;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Halaqah;
use App\Support\Pembinaan\AksesPembinaan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Halaqah tahfidz/BTQ: kelompok bimbingan dengan satu pembimbing (SPEC §6.7). Semua tulis lewat Action. */
class HalaqahResource extends Resource
{
    protected static ?string $model = Halaqah::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Tahfidz';

    protected static ?string $navigationLabel = 'Halaqah';

    protected static ?string $modelLabel = 'halaqah';

    protected static ?string $pluralModelLabel = 'Halaqah';

    protected static ?string $slug = 'halaqah';

    protected static ?int $navigationSort = 52;

    /** @return list<Component|Field> */
    private static function isian(bool $baru): array
    {
        return array_values(array_filter([
            $baru ? Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required() : null,
            TextInput::make('nama')->label('Nama halaqah')->required()->maxLength(100),
            $baru ? Select::make('jenis')->label('Jenis')->options(JenisHalaqah::class)->default(JenisHalaqah::Tahfidz->value)->required() : null,
            Select::make('pembimbing_id')->label('Pembimbing')->options(fn (): array => Pilihan::pegawai())->searchable(),
            TextInput::make('jadwal')->label('Jadwal')->placeholder('Ba\'da Subuh & Ba\'da Ashar')->maxLength(150),
            TextInput::make('tempat')->label('Tempat')->maxLength(100),
            TextInput::make('kapasitas')->label('Kapasitas')->numeric()->minValue(1)->maxValue(60)->default(15),
            $baru ? null : Toggle::make('is_aktif')->label('Aktif'),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->emptyStateHeading('Belum ada halaqah')
            ->emptyStateDescription('Buat halaqah lalu atur anggotanya agar pembimbing bisa mencatat setoran.')
            ->defaultSort('nama')
            ->modifyQueryUsing(function (Builder $query): Builder {
                $ids = AksesPembinaan::halaqah(Aksi::actor());

                return $query->with('pembimbing.user')->withCount('anggotaAktif')->when($ids !== null, fn (Builder $q) => $q->whereIn('id', $ids));
            })
            ->columns([
                TextColumn::make('nama')->label('Halaqah')->searchable()->description(fn (Halaqah $r): ?string => $r->jadwal),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('pembimbing_id')->label('Pembimbing')->formatStateUsing(fn (Halaqah $r): string => $r->pembimbing?->nama() ?? '—')->placeholder('—'),
                TextColumn::make('anggota_aktif_count')->label('Anggota')->alignEnd()
                    ->formatStateUsing(fn (Halaqah $r): string => $r->anggota_aktif_count.' / '.$r->kapasitas),
                TextColumn::make('tempat')->label('Tempat')->placeholder('—')->toggleable(),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(JenisHalaqah::class),
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah halaqah')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('tahfidz.halaqah'))
                    ->schema(self::isian(true))
                    ->action(fn (array $data) => Aksi::modal(app(BuatHalaqah::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('anggota')->label('Anggota')->icon(Heroicon::OutlinedUsers)
                    ->visible(fn (): bool => Aksi::bisa('tahfidz.halaqah'))
                    ->fillForm(fn (Halaqah $r): array => ['santri_ids' => $r->anggotaAktif()->pluck('santri_id')->all()])
                    ->schema([Pilihan::santri('santri_ids', true, 'Anggota')->helperText('Santri yang sudah di halaqah lain sejenis akan dipindahkan ke halaqah ini.')])
                    ->action(fn (Halaqah $r, array $data) => Aksi::modal(app(AturAnggotaHalaqah::class), ['halaqah_id' => $r->id, 'santri_ids' => array_map('intval', $data['santri_ids'] ?? [])])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('tahfidz.halaqah'))
                    ->fillForm(fn (Halaqah $r): array => $r->only(['nama', 'pembimbing_id', 'jadwal', 'tempat', 'kapasitas', 'is_aktif']))
                    ->schema(self::isian(false))
                    ->action(fn (Halaqah $r, array $data) => Aksi::modal(app(UbahHalaqah::class), ['id' => $r->id, ...$data])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageHalaqah::route('/')];
    }
}
