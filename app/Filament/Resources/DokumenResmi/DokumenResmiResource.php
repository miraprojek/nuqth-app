<?php

namespace App\Filament\Resources\DokumenResmi;

use App\Actions\Mutu\SimpanDokumenResmi;
use App\Filament\Resources\DokumenResmi\Pages\ManageDokumenResmi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\DokumenResmi;
use App\Mutu\Bidang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Dokumen Resmi (SPEC §6.9): arsip SK, kebijakan, pedoman, laporan dengan pencarian teks penuh pada judul, isi &
 * kata kunci (DokumenResmi::scopeCari). Dokumen bertanda rahasia hanya tampil bagi pengelola dokumen (mutu.dokumen).
 */
class DokumenResmiResource extends Resource
{
    protected static ?string $model = DokumenResmi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Dokumen Resmi';

    protected static ?string $modelLabel = 'dokumen resmi';

    protected static ?string $pluralModelLabel = 'Dokumen Resmi';

    protected static ?string $slug = 'mutu/dokumen';

    protected static ?int $navigationSort = 65;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('judul')->label('Judul')->required()->maxLength(191)->columnSpanFull(),
            Select::make('jenis')->label('Jenis')->options(Bidang::JENIS_DOKUMEN)->required(),
            TextInput::make('nomor')->label('Nomor')->maxLength(100),
            DatePicker::make('tanggal')->label('Tanggal')->native(false)->displayFormat('d/m/Y'),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Seluruh pondok'),
            TextInput::make('kata_kunci')->label('Kata kunci')->maxLength(255)->columnSpanFull(),
            Textarea::make('isi_teks')->label('Isi / ringkasan (untuk pencarian)')->rows(6)->maxLength(60000)->columnSpanFull(),
            FileUpload::make('berkas')->label('Berkas (PDF, maks. 20 MB)')->disk('local')->directory('mutu/dokumen')->visibility('private')
                ->acceptedFileTypes(['application/pdf'])->maxSize(20480),
            Toggle::make('rahasia')->label('Rahasia (hanya pengelola dokumen)')->inline(false),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $d = Aksi::polos($data);
        if (isset($d['tanggal'])) {
            $d['tanggal'] = substr((string) $d['tanggal'], 0, 10);
        }
        $d['rahasia'] = (bool) ($data['rahasia'] ?? false);

        return $d;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->when(! Aksi::bisa('mutu.dokumen'), fn (Builder $q) => $q->where('rahasia', false)))
            ->searchPlaceholder('Cari judul, nomor, atau isi dokumen…')
            ->emptyStateIcon(Heroicon::OutlinedArchiveBox)
            ->emptyStateHeading('Arsip dokumen masih kosong')
            ->emptyStateDescription('Arsipkan SK, kebijakan, dan pedoman beserta ringkasan isinya agar mudah dicari.')
            ->columns([
                TextColumn::make('judul')->label('Judul')->wrap()->weight('bold')
                    ->description(fn (DokumenResmi $record): ?string => $record->nomor)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->scopes(['cari' => [$search]])),
                TextColumn::make('jenis')->label('Jenis')->formatStateUsing(fn (string $state): string => Bidang::JENIS_DOKUMEN[$state] ?? $state)->badge(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable()->placeholder('—'),
                IconColumn::make('rahasia')->label('Rahasia')->boolean()->visible(fn (): bool => Aksi::bisa('mutu.dokumen')),
            ])
            ->filters([SelectFilter::make('jenis')->label('Jenis')->options(Bidang::JENIS_DOKUMEN)])
            ->headerActions([
                Action::make('tambah')->label('Arsipkan dokumen')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('mutu.dokumen'))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanDokumenResmi::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('baca')->label('Baca')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                    ->modalHeading(fn (DokumenResmi $record): string => $record->judul)
                    ->modalContent(fn (DokumenResmi $record) => view('filament.mutu.dokumen-baca', ['d' => $record]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalWidth('4xl'),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (): bool => Aksi::bisa('mutu.dokumen'))
                    ->fillForm(fn (DokumenResmi $record): array => ['judul' => $record->judul, 'jenis' => $record->jenis, 'nomor' => $record->nomor,
                        'tanggal' => $record->tanggal?->toDateString(), 'unit_id' => $record->unit_id, 'kata_kunci' => $record->kata_kunci,
                        'isi_teks' => $record->isi_teks, 'berkas' => $record->berkas, 'rahasia' => $record->rahasia])
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data, DokumenResmi $record) => Aksi::modal(app(SimpanDokumenResmi::class), [...self::input($data), 'dokumen_resmi_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDokumenResmi::route('/')];
    }
}
