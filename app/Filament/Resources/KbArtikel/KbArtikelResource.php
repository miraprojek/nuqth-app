<?php

namespace App\Filament\Resources\KbArtikel;

use App\Actions\Komunikasi\Bantuan\AjukanTiket;
use App\Actions\Komunikasi\Bantuan\SimpanArtikelKb;
use App\Filament\Resources\KbArtikel\Pages\ManageKbArtikel;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\KbArtikel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Basis Pengetahuan (KB): sumber jawaban AI Pusat Bantuan. Hanya artikel terbit yang dipakai AI. */
class KbArtikelResource extends Resource
{
    protected static ?string $model = KbArtikel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Basis Pengetahuan';

    protected static ?string $modelLabel = 'artikel';

    protected static ?string $pluralModelLabel = 'Basis Pengetahuan';

    protected static ?string $slug = 'layanan/basis-pengetahuan';

    protected static ?int $navigationSort = 72;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('judul')->label('Judul')->required()->maxLength(191)->columnSpanFull(),
            Select::make('kategori')->label('Kategori')->options(AjukanTiket::KATEGORI)->required(),
            TextInput::make('kata_kunci')->label('Kata kunci')->maxLength(255)->helperText('Pisahkan dengan koma; membantu pencarian AI.'),
            MarkdownEditor::make('isi')->label('Isi')->required()->maxLength(20000)->columnSpanFull(),
            Toggle::make('terbit')->label('Terbit (dipakai AI)')->default(true),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedBookOpen)
            ->emptyStateHeading('Belum ada artikel')
            ->columns([
                TextColumn::make('judul')->label('Judul')->searchable()->wrap(),
                TextColumn::make('kategori')->label('Kategori')->formatStateUsing(fn (string $state): string => AjukanTiket::KATEGORI[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('dilihat')->label('Dipakai')->extraAttributes(['class' => 'nq-angka'])->alignEnd()->sortable(),
                TextColumn::make('membantu')->label('Membantu')->extraAttributes(['class' => 'nq-angka'])->alignEnd()->sortable(),
                IconColumn::make('terbit')->label('Terbit')->boolean(),
            ])
            ->filters([SelectFilter::make('kategori')->label('Kategori')->options(AjukanTiket::KATEGORI)])
            ->headerActions([
                Action::make('tambah')->label('Tambah artikel')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('tiket.kb'))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanArtikelKb::class), [...Aksi::polos($data), 'terbit' => (bool) ($data['terbit'] ?? false)])),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('tiket.kb'))
                    ->fillForm(fn (KbArtikel $r): array => $r->only(['judul', 'kategori', 'kata_kunci', 'isi', 'terbit']))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data, KbArtikel $r) => Aksi::modal(app(SimpanArtikelKb::class), [...Aksi::polos($data), 'kb_artikel_id' => $r->id, 'terbit' => (bool) ($data['terbit'] ?? false)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageKbArtikel::route('/')];
    }
}
