<?php

namespace App\Filament\Resources\GaleriPondok;

use App\Actions\Cms\ArsipkanGaleri;
use App\Actions\Cms\HapusFotoGaleri;
use App\Actions\Cms\SimpanFotoGaleri;
use App\Actions\Cms\SimpanGaleriPondok;
use App\Enums\KategoriGaleri;
use App\Enums\SlotPublik;
use App\Filament\Resources\GaleriPondok\Pages\ManageGaleriPondok;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\IkonGaris;
use App\Models\GaleriFoto;
use App\Models\GaleriPondok;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Galeri Pondok (SPEC §6.16; D-117): foto yang otomatis tampil di Portal Publik — kartu foto hero (maks. 3, D-251),
 * 8 kartu galeri beranda (rasio 203:268), dan layar detail beserta foto pendukung. Admin mengganti foto tanpa menyentuh kode.
 */
class GaleriPondokResource extends Resource
{
    protected static ?string $model = GaleriPondok::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Galeri Pondok';

    protected static ?string $modelLabel = 'foto galeri';

    protected static ?string $pluralModelLabel = 'Galeri Pondok';

    protected static ?string $slug = 'publik/galeri';

    protected static ?int $navigationSort = 90;

    /** @return array<string, string> */
    public static function pilihanIkon(): array
    {
        return collect(array_keys(IkonGaris::PETA))->mapWithKeys(fn (string $k): array => [$k => Str::headline($k)])->all();
    }

    private static function unggahFoto(string $nama, string $label, bool $wajib): FileUpload
    {
        return FileUpload::make($nama)->label($label)->disk('public')->directory('galeri/asli')->visibility('public')
            ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(8192)
            ->helperText('JPG/PNG/WebP, maks. 8 MB. Sistem membuat versi hero, kartu 203:268, detail, dan thumbnail bulat (WebP) otomatis.')
            ->required($wajib);
    }

    /** @return array<int, Component> */
    private static function isian(bool $baru): array
    {
        return [
            Section::make('Tampilan publik')->schema([Grid::make(2)->schema([
                self::unggahFoto('foto_asli', 'Foto utama', $baru)->columnSpanFull(),
                TextInput::make('judul')->label('Judul lengkap')->required()->maxLength(150)->columnSpanFull(),
                TextInput::make('judul_singkat')->label('Judul singkat (judul di kartu)')->required()->maxLength(40),
                TextInput::make('subjudul_singkat')->label('Subjudul singkat')->maxLength(80),
                Select::make('kategori')->label('Kategori')->options(KategoriGaleri::class)->required(),
                Select::make('slot_publik')->label('Slot tampil')->options(SlotPublik::class)->required()->default(SlotPublik::Umum)
                    ->helperText('Hero: kartu foto besar di atas beranda (3 teratas, foto lanskap disarankan). Unggulan: 8 kartu galeri beranda. Umum: hanya di halaman Galeri.'),
                TextInput::make('urutan')->label('Urutan')->numeric()->integer()->minValue(0)->placeholder('otomatis di akhir'),
                TextInput::make('alt_teks')->label('Teks alternatif (aksesibilitas)')->maxLength(200),
                Toggle::make('is_tayang')->label('Tayang di publik')->default(true),
                DateTimePicker::make('terbit_pada')->label('Tayang mulai (opsional)')->native(false)->seconds(false),
            ])]),
            Section::make('Layar detail')->collapsed(! $baru)->schema([
                Textarea::make('deskripsi')->label('Deskripsi program/fasilitas')->rows(4)->maxLength(5000),
                Repeater::make('keunggulan')->label('Keunggulan (grid 3×2, maks. 6)')->maxItems(6)->grid(2)->defaultItems(0)
                    ->schema([
                        Select::make('ikon')->label('Ikon')->options(self::pilihanIkon())->default('centang')->searchable(),
                        TextInput::make('judul')->label('Judul')->required()->maxLength(60),
                        TextInput::make('teks')->label('Keterangan')->maxLength(160),
                    ]),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $d = Aksi::polos($data);
        $d['is_tayang'] = (bool) ($data['is_tayang'] ?? false);
        $d['keunggulan'] = array_values((array) ($data['keunggulan'] ?? []));
        if (isset($d['urutan'])) {
            $d['urutan'] = (int) $d['urutan'];
        }

        return $d;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('urutan')
            ->reorderable('urutan', fn (): bool => Aksi::bisa('cms.kelola'))
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('foto'))
            ->emptyStateIcon(Heroicon::OutlinedPhoto)
            ->emptyStateHeading('Galeri masih kosong')
            ->emptyStateDescription('Tambahkan foto dengan slot Hero untuk kartu foto di atas beranda, atau Unggulan untuk bagian galeri beranda. Selama kosong, beranda tetap rapi tanpa foto contoh.')
            ->columns([
                ImageColumn::make('foto_mini')->label('Foto')->disk('public')->circular()->imageSize(44)
                    ->getStateUsing(fn (GaleriPondok $record): ?string => $record->foto_mini ?? $record->foto_asli),
                TextColumn::make('judul_singkat')->label('Judul singkat')->searchable(['judul', 'judul_singkat'])->weight('bold')
                    ->description(fn (GaleriPondok $record): string => $record->judul),
                TextColumn::make('slot_publik')->label('Slot')->badge(),
                TextColumn::make('kategori')->label('Kategori')->badge()->color('gray'),
                TextColumn::make('urutan')->label('Urutan')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->sortable(),
                TextColumn::make('foto_count')->label('Pendukung')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->suffix(' foto'),
                IconColumn::make('is_tayang')->label('Tayang')->boolean(),
                TextColumn::make('varian')->label('Varian')->state(fn (GaleriPondok $record): string => $record->sudahDiolah() ? 'Siap' : 'Diolah')
                    ->badge()->color(fn (string $state): string => $state === 'Siap' ? 'success' : 'warning')
                    ->icon(fn (string $state): Heroicon => $state === 'Siap' ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedArrowPath),
            ])
            ->filters([
                SelectFilter::make('slot_publik')->label('Slot')->options(SlotPublik::class),
                SelectFilter::make('kategori')->label('Kategori')->options(KategoriGaleri::class),
                TrashedFilter::make()->label('Arsip'),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah foto')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('cms.kelola'))
                    ->schema(self::isian(true))->modalWidth('4xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanGaleriPondok::class), self::input($data))),
                Action::make('lihatPublik')->label('Lihat beranda publik')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                    ->url(fn (): string => route('beranda'), shouldOpenInNewTab: true),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (GaleriPondok $record): bool => Aksi::bisa('cms.kelola') && ! $record->trashed())
                    ->fillForm(fn (GaleriPondok $record): array => [
                        ...$record->only(['judul', 'judul_singkat', 'subjudul_singkat', 'kategori', 'slot_publik', 'urutan', 'alt_teks', 'is_tayang', 'deskripsi', 'keunggulan', 'foto_asli']),
                        'terbit_pada' => $record->terbit_pada?->toDateTimeString(),
                    ])
                    ->schema(self::isian(false))->modalWidth('4xl')
                    ->action(fn (array $data, GaleriPondok $record) => Aksi::modal(app(SimpanGaleriPondok::class), [...self::input($data), 'galeri_pondok_id' => $record->id])),
                Action::make('fotoTambah')->label('Foto pendukung')->icon(Heroicon::OutlinedRectangleStack)->color('gray')
                    ->visible(fn (GaleriPondok $record): bool => Aksi::bisa('cms.kelola') && ! $record->trashed())
                    ->modalDescription('Foto tambahan untuk thumbnail layar detail (3 tampil, sisanya menjadi "+N").')
                    ->schema([
                        FileUpload::make('berkas')->label('Foto (boleh lebih dari satu)')->multiple()->maxFiles(12)->disk('public')->directory('galeri/asli')
                            ->visibility('public')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(8192)->required(),
                        TextInput::make('keterangan')->label('Keterangan (opsional, untuk semua foto)')->maxLength(200),
                    ])
                    ->action(function (array $data, GaleriPondok $record): void {
                        foreach ((array) $data['berkas'] as $path) {
                            Aksi::modal(app(SimpanFotoGaleri::class), Aksi::polos(['galeri_pondok_id' => $record->id, 'foto_asli' => $path, 'keterangan' => $data['keterangan'] ?? null]));
                        }
                    }),
                Action::make('fotoArsip')->label('Arsipkan foto pendukung')->icon(Heroicon::OutlinedArchiveBox)->color('gray')
                    ->visible(fn (GaleriPondok $record): bool => Aksi::bisa('cms.kelola') && $record->foto_count > 0)
                    ->schema([Select::make('galeri_foto_id')->label('Foto')->required()
                        ->options(fn (GaleriPondok $record): array => $record->foto->mapWithKeys(fn (GaleriFoto $f): array => [$f->id => '#'.$f->urutan.' '.($f->keterangan ?? basename((string) $f->foto_asli))])->all())])
                    ->action(fn (array $data) => Aksi::modal(app(HapusFotoGaleri::class), ['galeri_foto_id' => (int) $data['galeri_foto_id']])),
                Action::make('arsip')->label(fn (GaleriPondok $record): string => $record->trashed() ? 'Pulihkan' : 'Arsipkan')
                    ->icon(fn (GaleriPondok $record): Heroicon => $record->trashed() ? Heroicon::OutlinedArrowUturnLeft : Heroicon::OutlinedArchiveBox)
                    ->color('gray')->requiresConfirmation()->visible(fn (): bool => Aksi::bisa('cms.kelola'))
                    ->action(fn (GaleriPondok $record) => Aksi::modal(app(ArsipkanGaleri::class), ['galeri_pondok_id' => $record->id, 'pulihkan' => $record->trashed()])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGaleriPondok::route('/')];
    }
}
