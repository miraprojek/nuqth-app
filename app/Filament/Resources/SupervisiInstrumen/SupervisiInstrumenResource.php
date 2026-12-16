<?php

namespace App\Filament\Resources\SupervisiInstrumen;

use App\Actions\Kinerja\SimpanInstrumenSupervisi;
use App\Filament\Resources\SupervisiInstrumen\Pages\ManageSupervisiInstrumen;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\SupervisiInstrumen;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Instrumen supervisi akademik: daftar butir {kode, aspek, bobot}, skor tiap butir 1–4 (SPEC §6.8). */
class SupervisiInstrumenResource extends Resource
{
    protected static ?string $model = SupervisiInstrumen::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Instrumen Supervisi';

    protected static ?string $modelLabel = 'instrumen supervisi';

    protected static ?string $pluralModelLabel = 'Instrumen Supervisi';

    protected static ?string $slug = 'kinerja/instrumen-supervisi';

    protected static ?int $navigationSort = 42;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [
            TextInput::make('nama')->label('Nama instrumen')->required()->maxLength(150),
            Select::make('jenis')->label('Jenis')->options(SimpanInstrumenSupervisi::JENIS)->required()->default('pembelajaran'),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit'),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
            Repeater::make('butir')->label('Butir penilaian')->required()->minItems(1)->maxItems(60)->columns(6)->reorderable()
                ->schema([
                    TextInput::make('kode')->label('Kode')->required()->maxLength(10)->columnSpan(1),
                    TextInput::make('aspek')->label('Aspek yang diamati')->required()->maxLength(255)->columnSpan(4),
                    TextInput::make('bobot')->label('Bobot')->numeric()->integer()->minValue(1)->maxValue(10)->default(1)->required()->columnSpan(1),
                ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        return [...Aksi::polos($data), 'is_aktif' => (bool) ($data['is_aktif'] ?? true),
            'butir' => array_values(array_map(fn (array $b): array => ['kode' => (string) $b['kode'], 'aspek' => (string) $b['aspek'], 'bobot' => (int) $b['bobot']], (array) ($data['butir'] ?? [])))];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentList)
            ->emptyStateHeading('Belum ada instrumen')
            ->emptyStateDescription('Buat instrumen berisi butir yang diamati saat supervisi kelas.')
            ->columns([
                TextColumn::make('nama')->label('Instrumen')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->formatStateUsing(fn (string $state): string => SimpanInstrumenSupervisi::JENIS[$state] ?? $state),
                TextColumn::make('jumlah_butir')->label('Butir')->alignEnd()->extraAttributes(['class' => 'nq-angka'])
                    ->state(fn (SupervisiInstrumen $record): int => count((array) $record->butir)),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Instrumen baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('kinerja.supervisi'))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanInstrumenSupervisi::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('kinerja.supervisi'))
                    ->fillForm(fn (SupervisiInstrumen $record): array => ['nama' => $record->nama, 'jenis' => $record->jenis, 'unit_id' => $record->unit_id,
                        'is_aktif' => $record->is_aktif, 'butir' => (array) $record->butir])
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data, SupervisiInstrumen $record) => Aksi::modal(app(SimpanInstrumenSupervisi::class), [...self::input($data), 'supervisi_instrumen_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSupervisiInstrumen::route('/')];
    }
}
