<?php

namespace App\Filament\Resources\KasusBk;

use App\Actions\Bk\BukaKasusBk;
use App\Actions\Bk\UbahStatusKasus;
use App\Enums\KategoriKasus;
use App\Enums\StatusKasus;
use App\Filament\Resources\KasusBk\Pages\ManageKasusBk;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\KasusBk;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Rekap kasus Bimbingan Konseling per santri (SPEC §6.7 BK). Isi sesi konseling disimpan terpisah & terenkripsi. */
class KasusBkResource extends Resource
{
    protected static ?string $model = KasusBk::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolderOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'BK & Disiplin';

    protected static ?string $navigationLabel = 'Kasus BK';

    protected static ?string $modelLabel = 'kasus BK';

    protected static ?string $pluralModelLabel = 'Kasus BK';

    protected static ?string $slug = 'kasus-bk';

    protected static ?int $navigationSort = 73;

    public static function getNavigationBadge(): ?string
    {
        $n = KasusBk::query()->where('status', StatusKasus::Terbuka->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    /** @return array<int, string> */
    private static function pilihanPenanggung(): array
    {
        return User::query()->where('status', User::STATUS_AKTIF)->whereHas('roles', fn (Builder $q) => $q->whereIn('name', ['konselor', 'wakil_kesiswaan', 'mudir', 'wali_kelas']))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedFolderOpen)
            ->emptyStateHeading('Belum ada kasus BK')
            ->emptyStateDescription('Kasus dibuka dari catatan pelanggaran, kejadian asrama, laporan perundungan, atau manual.')
            ->defaultSort('tanggal_buka', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri.kelas', 'penanggungJawab'])->withCount('konseling'))
            ->columns([
                TextColumn::make('judul')->label('Kasus')->searchable()->wrap()->description(fn (KasusBk $r): string => $r->santri->nama.' · '.($r->santri->kelas->nama ?? '')),
                TextColumn::make('kategori')->label('Kategori')->badge(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('tanggal_buka')->label('Dibuka')->date('d/m/Y')->sortable(),
                TextColumn::make('konseling_count')->label('Sesi')->alignEnd(),
                TextColumn::make('penanggungJawab.name')->label('Penanggung jawab')->placeholder('—')->toggleable(),
                TextColumn::make('sumber')->label('Sumber')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusKasus::class),
                SelectFilter::make('kategori')->label('Kategori')->options(KategoriKasus::class),
            ])
            ->headerActions([
                Action::make('buka')->label('Buka kasus')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('bk.kasus'))
                    ->schema([
                        Pilihan::santri()->required(),
                        TextInput::make('judul')->label('Judul kasus')->required()->maxLength(200),
                        Select::make('kategori')->label('Kategori')->options(KategoriKasus::class)->required(),
                        Textarea::make('ringkasan')->label('Ringkasan (tanpa detail rahasia)')->rows(3)->maxLength(2000),
                        Select::make('penanggung_jawab_id')->label('Penanggung jawab')->options(fn (): array => self::pilihanPenanggung())->searchable(),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(BukaKasusBk::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('status')->label('Ubah status')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (KasusBk $r): bool => $r->status !== StatusKasus::Selesai && Aksi::bisa('bk.kasus'))
                    ->fillForm(fn (KasusBk $r): array => ['status' => $r->status->value, 'ringkasan' => $r->ringkasan, 'rujukan_ke' => $r->rujukan_ke])
                    ->schema([
                        Select::make('status')->label('Status')->options(StatusKasus::class)->required()->live(),
                        TextInput::make('rujukan_ke')->label('Dirujuk ke')->maxLength(150)
                            ->visible(fn (Get $get): bool => in_array($get('status'), [StatusKasus::Dirujuk, StatusKasus::Dirujuk->value], true)),
                        Textarea::make('ringkasan')->label('Ringkasan')->rows(3)->maxLength(2000),
                    ])
                    ->action(fn (KasusBk $r, array $data) => Aksi::modal(app(UbahStatusKasus::class), ['id' => $r->id, ...Aksi::polos($data)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageKasusBk::route('/')];
    }
}
