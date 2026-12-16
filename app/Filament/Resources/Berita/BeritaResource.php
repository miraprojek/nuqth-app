<?php

namespace App\Filament\Resources\Berita;

use App\Actions\Cms\SimpanBerita;
use App\Actions\Cms\TerbitkanBerita;
use App\Enums\StatusBerita;
use App\Filament\Resources\Berita\Pages\ManageBerita;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Berita;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Berita website publik (SPEC §6.16): draf → terbit (terjadwal), isi HTML disaring allowlist. */
class BeritaResource extends Resource
{
    protected static ?string $model = Berita::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Berita Publik';

    protected static ?string $modelLabel = 'berita';

    protected static ?string $pluralModelLabel = 'Berita Publik';

    protected static ?string $slug = 'publik/berita';

    protected static ?int $navigationSort = 91;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [
            TextInput::make('judul')->label('Judul')->required()->maxLength(191),
            TextInput::make('ringkasan')->label('Ringkasan (kartu beranda)')->maxLength(300),
            FileUpload::make('foto_asli')->label('Foto sampul')->disk('public')->directory('galeri/asli')->visibility('public')->image()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(8192),
            RichEditor::make('isi')->label('Isi')->required()
                ->toolbarButtons([['bold', 'italic', 'underline', 'strike', 'link'], ['h2', 'h3', 'blockquote', 'bulletList', 'orderedList'], ['undo', 'redo']]),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('penulis'))
            ->emptyStateIcon(Heroicon::OutlinedNewspaper)
            ->emptyStateHeading('Belum ada berita')
            ->emptyStateDescription('Berita yang diterbitkan tampil di beranda publik dan halaman /berita.')
            ->columns([
                ImageColumn::make('foto_mini')->label('')->disk('public')->imageSize(40)->getStateUsing(fn (Berita $record): ?string => $record->foto_mini ?? $record->foto_asli),
                TextColumn::make('judul')->label('Judul')->searchable()->wrap()->description(fn (Berita $record): ?string => $record->ringkasan),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('terbit_pada')->label('Terbit')->dateTime('d/m/Y H:i')->placeholder('—')->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('penulis.name')->label('Penulis')->placeholder('—'),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusBerita::class)])
            ->headerActions([
                Action::make('tambah')->label('Tulis berita')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('cms.kelola'))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanBerita::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('cms.kelola'))
                    ->fillForm(fn (Berita $record): array => $record->only(['judul', 'ringkasan', 'isi', 'foto_asli']))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data, Berita $record) => Aksi::modal(app(SimpanBerita::class), [...Aksi::polos($data), 'berita_id' => $record->id])),
                Action::make('terbit')->label('Terbitkan')->icon(Heroicon::OutlinedGlobeAlt)->color('success')
                    ->visible(fn (Berita $record): bool => Aksi::bisa('cms.terbit') && $record->status === StatusBerita::Draf)
                    ->schema([DateTimePicker::make('terbit_pada')->label('Terbit pada (kosong = sekarang)')->native(false)->seconds(false)])
                    ->action(fn (array $data, Berita $record) => Aksi::modal(app(TerbitkanBerita::class), Aksi::polos(['berita_id' => $record->id, 'aksi' => 'terbit', 'terbit_pada' => $data['terbit_pada'] ?? null]))),
                Action::make('tarik')->label('Tarik ke draf')->icon(Heroicon::OutlinedEyeSlash)->color('gray')->requiresConfirmation()
                    ->visible(fn (Berita $record): bool => Aksi::bisa('cms.terbit') && $record->status === StatusBerita::Terbit)
                    ->action(fn (Berita $record) => Aksi::modal(app(TerbitkanBerita::class), ['berita_id' => $record->id, 'aksi' => 'tarik'])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBerita::route('/')];
    }
}
