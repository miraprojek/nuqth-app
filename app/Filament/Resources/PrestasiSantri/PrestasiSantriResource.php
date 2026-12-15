<?php

namespace App\Filament\Resources\PrestasiSantri;

use App\Actions\Bk\BatalkanCatatanPoin;
use App\Actions\Bk\CatatPrestasi;
use App\Enums\BidangPrestasi;
use App\Enums\JenisPoin;
use App\Enums\TingkatPrestasi;
use App\Filament\Resources\Pelanggaran\PelanggaranResource;
use App\Filament\Resources\PrestasiSantri\Pages\ManagePrestasiSantri;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\PrestasiSantri;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Rekap prestasi & talenta santri (SPEC §6.7 Kesiswaan); prestasi berkategori poin mengurangi poin disiplin. */
class PrestasiSantriResource extends Resource
{
    protected static ?string $model = PrestasiSantri::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Kesiswaan';

    protected static ?string $navigationLabel = 'Prestasi & Talenta';

    protected static ?string $modelLabel = 'prestasi';

    protected static ?string $pluralModelLabel = 'Prestasi & Talenta';

    protected static ?string $slug = 'prestasi-santri';

    protected static ?int $navigationSort = 92;

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedTrophy)
            ->emptyStateHeading('Belum ada prestasi tercatat')
            ->emptyStateDescription('Catat prestasi lomba, tahfidz, olahraga, dan talenta lain santri.')
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('santri.kelas'))
            ->groups([
                Group::make('bidang')->label('Bidang'),
                Group::make('tingkat')->label('Tingkat'),
            ])
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (PrestasiSantri $r): string => $r->santri->kelas->nama ?? ''),
                TextColumn::make('judul')->label('Prestasi')->searchable()->wrap()
                    ->description(fn (PrestasiSantri $r): string => trim(($r->peringkat ?? '').' · '.($r->penyelenggara ?? ''), ' ·')),
                TextColumn::make('bidang')->label('Bidang')->badge(),
                TextColumn::make('tingkat')->label('Tingkat')->badge()->extraAttributes(['class' => 'nq-lencana-emas']),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('poin')->label('Poin')->alignEnd()->formatStateUsing(fn (int $state): string => $state > 0 ? '−'.$state : '0'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'batal' ? 'Dibatalkan' : 'Tercatat')
                    ->color(fn (string $state): string => $state === 'batal' ? 'gray' : 'success')
                    ->icon(fn (string $state): Heroicon => $state === 'batal' ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(['tercatat' => 'Tercatat', 'batal' => 'Dibatalkan'])->default('tercatat'),
                SelectFilter::make('bidang')->label('Bidang')->options(BidangPrestasi::class),
                SelectFilter::make('tingkat')->label('Tingkat')->options(TingkatPrestasi::class),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat prestasi')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('bk.catat'))
                    ->schema([
                        Pilihan::santri()->required(),
                        TextInput::make('judul')->label('Prestasi / lomba')->required()->maxLength(200),
                        Grid::make(2)->schema([
                            Select::make('bidang')->label('Bidang')->options(BidangPrestasi::class)->required(),
                            Select::make('tingkat')->label('Tingkat')->options(TingkatPrestasi::class)->required(),
                            TextInput::make('peringkat')->label('Peringkat')->placeholder('Juara 1')->maxLength(50),
                            DatePicker::make('tanggal')->label('Tanggal')->default(now())->maxDate(now())->required(),
                        ]),
                        TextInput::make('penyelenggara')->label('Penyelenggara')->maxLength(150),
                        Select::make('pelanggaran_kategori_id')->label('Kategori poin prestasi (opsional)')->options(fn (): array => PelanggaranResource::pilihanKategori(JenisPoin::Prestasi))
                            ->helperText('Bila dipilih, poinnya mengurangi poin pelanggaran.'),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(CatatPrestasi::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('batal')->label('Batalkan')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (PrestasiSantri $r): bool => $r->status === 'tercatat' && Aksi::bisa('bk.batal'))
                    ->schema([TextInput::make('alasan')->label('Alasan pembatalan')->required()->minLength(5)->maxLength(255)])
                    ->action(fn (PrestasiSantri $r, array $data) => Aksi::modal(app(BatalkanCatatanPoin::class), ['jenis' => 'prestasi', 'id' => $r->id, 'alasan' => $data['alasan']])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePrestasiSantri::route('/')];
    }
}
