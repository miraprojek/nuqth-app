<?php

namespace App\Filament\Resources\TabunganMutasi;

use App\Actions\Keuangan\MutasiTabunganSantri;
use App\Filament\Resources\TabunganMutasi\Pages\ManageTabunganMutasi;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\TabunganMutasi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Tabungan santri (D-090): setor/tarik dengan saldo berjalan; dana titipan dicatat sebagai Utang Tabungan Santri.
 */
class TabunganMutasiResource extends Resource
{
    protected static ?string $model = TabunganMutasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Tabungan Santri';

    protected static ?string $modelLabel = 'mutasi tabungan';

    protected static ?string $pluralModelLabel = 'Tabungan Santri';

    protected static ?string $slug = 'keuangan/tabungan';

    protected static ?int $navigationSort = 58;

    public static function getNavigationLabel(): string
    {
        return 'Tabungan '.istilah('santri');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('rekening.santri'))
            ->emptyStateIcon(Heroicon::OutlinedBuildingStorefront)
            ->emptyStateHeading('Belum ada mutasi tabungan')
            ->emptyStateDescription('Rekening tabungan dibuka otomatis pada setoran pertama.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('rekening.santri.nama')->label(istilah('santri'))->description(fn (TabunganMutasi $r): ?string => $r->rekening?->nomor),
                TextColumn::make('jenis')->label('Jenis')->badge()->color(fn (string $state): string => $state === 'setor' ? 'success' : 'warning')
                    ->formatStateUsing(fn (string $state): string => $state === 'setor' ? '+ Setor' : '− Tarik'),
                AksiKeuangan::kolomRupiah('jumlah', 'Jumlah'),
                AksiKeuangan::kolomRupiah('saldo_setelah', 'Saldo'),
                TextColumn::make('status')->label('Status')->badge()->color(fn (string $state): string => $state === 'aktif' ? 'success' : 'gray'),
            ])
            ->filters([SelectFilter::make('jenis')->label('Jenis')->options(['setor' => 'Setor', 'tarik' => 'Tarik'])])
            ->headerActions([
                ActionGroup::make([self::aksi('setor', 'Setoran', Heroicon::OutlinedArrowDownTray), self::aksi('tarik', 'Penarikan', Heroicon::OutlinedArrowUpTray)])
                    ->label('Catat mutasi')->icon(Heroicon::OutlinedPlus)->button()->visible(fn (): bool => Aksi::bisa('tabungan.kelola')),
            ])
            ->recordActions([
                AksiKeuangan::ajukanVoid('tabungan_mutasi', fn (TabunganMutasi $r): bool => $r->status === 'aktif', 'Batalkan'),
            ]);
    }

    private static function aksi(string $jenis, string $label, Heroicon $ikon): Action
    {
        return Action::make($jenis)->label($label)->icon($ikon)
            ->schema([
                Pilihan::santri()->required(),
                PilihanKeuangan::rupiah('jumlah')->required()->minValue(1000),
                Select::make('akun_kas_id')->label('Kas/bank')->options(fn (): array => PilihanKeuangan::kasBank()),
                TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
            ])
            ->action(fn (array $data) => Aksi::modal(app(MutasiTabunganSantri::class), [...Aksi::polos($data), 'jenis' => $jenis, 'jumlah' => (int) $data['jumlah']]));
    }

    public static function getPages(): array
    {
        return ['index' => ManageTabunganMutasi::route('/')];
    }
}
