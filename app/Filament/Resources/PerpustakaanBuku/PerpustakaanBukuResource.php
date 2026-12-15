<?php

namespace App\Filament\Resources\PerpustakaanBuku;

use App\Actions\Komunikasi\Perpustakaan\SimpanBuku;
use App\Actions\Komunikasi\Perpustakaan\TambahEksemplar;
use App\Filament\Resources\PerpustakaanBuku\Pages\ManagePerpustakaanBuku;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\PerpustakaanBuku;
use App\Models\PerpustakaanKategori;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Katalog perpustakaan (SPEC §6.13): buku, eksemplar ber-barcode (B00001-001), dan buku digital PDF
 * (disimpan privat; dibuka lewat unduhan tercatat).
 */
class PerpustakaanBukuResource extends Resource
{
    public const BAHASA = ['id' => 'Indonesia', 'ar' => 'Arab', 'en' => 'Inggris'];

    protected static ?string $model = PerpustakaanBuku::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookmarkSquare;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Katalog Perpustakaan';

    protected static ?string $modelLabel = 'buku';

    protected static ?string $pluralModelLabel = 'Katalog Perpustakaan';

    protected static ?string $slug = 'layanan/perpustakaan';

    protected static ?int $navigationSort = 80;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('perpustakaan') && parent::canAccess();
    }

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('judul')->label('Judul')->required()->maxLength(255)->columnSpanFull(),
            TextInput::make('pengarang')->label('Pengarang')->maxLength(191),
            TextInput::make('penerbit')->label('Penerbit')->maxLength(150),
            TextInput::make('tahun_terbit')->label('Tahun terbit')->numeric()->minValue(1000)->maxValue((int) date('Y') + 1),
            TextInput::make('isbn')->label('ISBN')->maxLength(20),
            Select::make('perpustakaan_kategori_id')->label('Kategori')->options(fn (): array => PerpustakaanKategori::query()->orderBy('nama')->pluck('nama', 'id')->all()),
            Select::make('bahasa')->label('Bahasa')->options(self::BAHASA)->default('id'),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Bersama'),
            FileUpload::make('berkas_digital')->label('Buku digital (PDF, opsional)')->disk('local')->directory('perpustakaan/digital')
                ->visibility('private')->acceptedFileTypes(['application/pdf'])->maxSize(51200),
            Textarea::make('sinopsis')->label('Sinopsis')->rows(3)->maxLength(5000)->columnSpanFull(),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('judul')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('kategori')->withCount(['eksemplar', 'eksemplar as tersedia_count' => fn (Builder $w) => $w->where('status', 'tersedia')]))
            ->emptyStateIcon(Heroicon::OutlinedBookmarkSquare)
            ->emptyStateHeading('Katalog masih kosong')
            ->columns([
                TextColumn::make('judul')->label('Judul')->searchable()->wrap()->description(fn (PerpustakaanBuku $r): ?string => $r->pengarang),
                TextColumn::make('kategori.nama')->label('Kategori')->placeholder('—'),
                TextColumn::make('bahasa')->label('Bahasa')->formatStateUsing(fn (string $state): string => self::BAHASA[$state] ?? $state),
                TextColumn::make('isbn')->label('ISBN')->fontFamily('mono')->placeholder('—')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tersedia')->label('Tersedia')->extraAttributes(['class' => 'nq-angka'])->alignEnd()
                    ->state(fn (PerpustakaanBuku $r): string => ((int) $r->getAttribute('tersedia_count')).' / '.((int) $r->getAttribute('eksemplar_count'))),
                IconColumn::make('berkas_digital')->label('Digital')->boolean()->state(fn (PerpustakaanBuku $r): bool => $r->berkas_digital !== null),
            ])
            ->filters([
                SelectFilter::make('perpustakaan_kategori_id')->label('Kategori')->options(fn (): array => PerpustakaanKategori::query()->pluck('nama', 'id')->all()),
                TernaryFilter::make('digital')->label('Buku digital')->queries(
                    true: fn (Builder $q) => $q->whereNotNull('berkas_digital'), false: fn (Builder $q) => $q->whereNull('berkas_digital')),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah buku')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('perpustakaan.kelola'))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanBuku::class), [...Aksi::polos($data), 'tahun_terbit' => filled($data['tahun_terbit'] ?? null) ? (int) $data['tahun_terbit'] : null])),
            ])
            ->recordActions([
                Action::make('baca')->label('Baca')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                    ->visible(fn (PerpustakaanBuku $r): bool => $r->berkas_digital !== null)
                    ->url(fn (PerpustakaanBuku $r): string => route('filament.admin.layanan.buku-digital', $r->id), shouldOpenInNewTab: true),
                Action::make('eksemplar')->label('Tambah eksemplar')->icon(Heroicon::OutlinedSquare2Stack)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('perpustakaan.kelola'))
                    ->schema([
                        TextInput::make('jumlah')->label('Jumlah')->numeric()->minValue(1)->maxValue(100)->default(1)->required(),
                        TextInput::make('lokasi_rak')->label('Lokasi rak')->maxLength(30),
                    ])
                    ->action(fn (array $data, PerpustakaanBuku $r) => Aksi::modal(app(TambahEksemplar::class), ['perpustakaan_buku_id' => $r->id, 'jumlah' => (int) $data['jumlah'], 'lokasi_rak' => $data['lokasi_rak'] ?? null])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('perpustakaan.kelola'))
                    ->fillForm(fn (PerpustakaanBuku $r): array => $r->only(['judul', 'pengarang', 'penerbit', 'tahun_terbit', 'isbn', 'perpustakaan_kategori_id', 'bahasa', 'unit_id', 'berkas_digital', 'sinopsis']))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data, PerpustakaanBuku $r) => Aksi::modal(app(SimpanBuku::class), [...Aksi::polos($data), 'perpustakaan_buku_id' => $r->id,
                        'tahun_terbit' => filled($data['tahun_terbit'] ?? null) ? (int) $data['tahun_terbit'] : null])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePerpustakaanBuku::route('/')];
    }
}
