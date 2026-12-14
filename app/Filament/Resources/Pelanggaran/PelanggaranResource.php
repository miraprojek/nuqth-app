<?php

namespace App\Filament\Resources\Pelanggaran;

use App\Actions\Bk\BatalkanCatatanPoin;
use App\Actions\Bk\CatatPelanggaran;
use App\Enums\JenisPoin;
use App\Filament\Resources\Pelanggaran\Pages\ManagePelanggaran;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\KategoriPoin;
use App\Models\Pelanggaran;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Catatan pelanggaran santri (SPEC §6.7 BK). Mencatat memicu ambang poin; surat panggilan wali
 * diterbitkan otomatis saat ambang surat panggilan terlewati (D-067).
 */
class PelanggaranResource extends Resource
{
    protected static ?string $model = Pelanggaran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'BK & Disiplin';

    protected static ?string $navigationLabel = 'Pelanggaran';

    protected static ?string $modelLabel = 'pelanggaran';

    protected static ?string $pluralModelLabel = 'Pelanggaran';

    protected static ?string $slug = 'pelanggaran';

    protected static ?int $navigationSort = 71;

    /** @return array<string, array<int, string>> */
    public static function pilihanKategori(JenisPoin $jenis): array
    {
        return KategoriPoin::query()->where('jenis', $jenis->value)->where('is_aktif', true)->orderBy('tingkat')->orderBy('kode')->get()
            ->groupBy(fn (KategoriPoin $k): string => $k->tingkat?->getLabel() ?? 'Umum')
            ->map(fn ($g): array => $g->mapWithKeys(fn (KategoriPoin $k): array => [$k->id => $k->labelLengkap()])->all())
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedShieldCheck)
            ->emptyStateHeading('Belum ada pelanggaran tercatat')
            ->emptyStateDescription('Pelanggaran yang dicatat akan menambah poin dan dipantau terhadap ambang.')
            ->defaultSort('waktu', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri.kelas', 'kategori', 'pelapor']))
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (Pelanggaran $r): string => $r->santri->kelas->nama ?? ''),
                TextColumn::make('kategori.nama')->label('Pelanggaran')->wrap()->description(fn (Pelanggaran $r): ?string => $r->uraian),
                TextColumn::make('kategori.tingkat')->label('Tingkat')->badge()->placeholder('—'),
                TextColumn::make('poin')->label('Poin')->alignEnd(),
                TextColumn::make('waktu')->label('Waktu')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'batal' ? 'Dibatalkan' : 'Tercatat')
                    ->color(fn (string $state): string => $state === 'batal' ? 'gray' : 'danger')
                    ->icon(fn (string $state): Heroicon => $state === 'batal' ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedExclamationCircle),
                TextColumn::make('pelapor.name')->label('Pencatat')->placeholder('Sistem')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(['tercatat' => 'Tercatat', 'batal' => 'Dibatalkan'])->default('tercatat'),
                SelectFilter::make('pelanggaran_kategori_id')->label('Kategori')->options(fn (): array => self::pilihanKategori(JenisPoin::Pelanggaran))->searchable(),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat pelanggaran')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('bk.catat'))
                    ->schema([
                        Pilihan::santri()->required(),
                        Select::make('pelanggaran_kategori_id')->label('Jenis pelanggaran')->options(fn (): array => self::pilihanKategori(JenisPoin::Pelanggaran))->searchable()->required(),
                        DateTimePicker::make('waktu')->label('Waktu')->seconds(false)->default(now())->maxDate(now()),
                        TextInput::make('lokasi')->label('Lokasi')->maxLength(150),
                        Textarea::make('uraian')->label('Uraian')->rows(2)->maxLength(1000),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(CatatPelanggaran::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('batal')->label('Batalkan')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (Pelanggaran $r): bool => $r->status === 'tercatat' && Aksi::bisa('bk.batal'))
                    ->modalDescription('Poin dikurangkan dari rekap. Tindakan/surat yang sudah terbit tidak otomatis dicabut.')
                    ->schema([TextInput::make('alasan')->label('Alasan pembatalan')->required()->minLength(5)->maxLength(255)])
                    ->action(fn (Pelanggaran $r, array $data) => Aksi::modal(app(BatalkanCatatanPoin::class), ['jenis' => 'pelanggaran', 'id' => $r->id, 'alasan' => $data['alasan']])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePelanggaran::route('/')];
    }
}
