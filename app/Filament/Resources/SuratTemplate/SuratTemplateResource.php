<?php

namespace App\Filament\Resources\SuratTemplate;

use App\Actions\Surat\SimpanTemplatSurat;
use App\Filament\Resources\SuratTemplate\Pages\ManageSuratTemplate;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\SuratTemplate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Templat surat (keterangan santri, undangan, umum). Kode templat = kode klasifikasi pada nomor surat. */
class SuratTemplateResource extends Resource
{
    public const JENIS = ['keterangan_santri' => 'Keterangan santri', 'undangan' => 'Undangan', 'umum' => 'Umum'];

    protected static ?string $model = SuratTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Templat Surat';

    protected static ?string $modelLabel = 'templat surat';

    protected static ?string $pluralModelLabel = 'Templat Surat';

    protected static ?string $slug = 'layanan/templat-surat';

    protected static ?int $navigationSort = 75;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('kode')->label('Kode')->required()->maxLength(20)->placeholder('SKS'),
            TextInput::make('nama')->label('Nama')->required()->maxLength(150),
            Select::make('jenis')->label('Jenis')->options(self::JENIS)->required()->default('umum'),
            TextInput::make('perihal')->label('Perihal bawaan')->maxLength(255),
            Textarea::make('isi')->label('Isi templat')->required()->rows(10)->maxLength(10000)->columnSpanFull()
                ->helperText('Penanda: {nama_santri} {nis} {nisn} {kelas} {jk} {ttl} {alamat} {nama_wali} {tanggal} {pondok}.'),
            Toggle::make('aktif')->label('Aktif')->default(true),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode')
            ->emptyStateIcon(Heroicon::OutlinedDocumentDuplicate)
            ->emptyStateHeading('Belum ada templat surat')
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono'),
                TextColumn::make('nama')->label('Nama')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->formatStateUsing(fn (string $state): string => self::JENIS[$state] ?? $state)->badge()->color('gray'),
                IconColumn::make('aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah templat')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('surat.template'))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanTemplatSurat::class), [...Aksi::polos($data), 'kode' => strtoupper((string) $data['kode']), 'aktif' => (bool) ($data['aktif'] ?? false)])),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('surat.template'))
                    ->fillForm(fn (SuratTemplate $r): array => $r->only(['kode', 'nama', 'jenis', 'perihal', 'isi', 'aktif']))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data, SuratTemplate $r) => Aksi::modal(app(SimpanTemplatSurat::class), [...Aksi::polos($data), 'surat_template_id' => $r->id, 'kode' => strtoupper((string) $data['kode']), 'aktif' => (bool) ($data['aktif'] ?? false)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuratTemplate::route('/')];
    }
}
