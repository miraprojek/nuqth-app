<?php

namespace App\Filament\Resources\AkreditasiButir;

use App\Actions\Mutu\LampirkanBuktiAkreditasi;
use App\Actions\Mutu\SimpanButirAkreditasi;
use App\Filament\Resources\AkreditasiButir\Pages\ManageAkreditasiButir;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\AkreditasiButir;
use App\Models\DokumenResmi;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Akreditasi (feature flag `akreditasi`, SPEC §6.9): butir instrumen, skor penilaian mandiri 1–4, dan bukti. */
class AkreditasiButirResource extends Resource
{
    public const SKOR = [1 => '1 — Kurang', 2 => '2 — Cukup', 3 => '3 — Baik', 4 => '4 — Unggul'];

    protected static ?string $model = AkreditasiButir::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Akreditasi';

    protected static ?string $modelLabel = 'butir akreditasi';

    protected static ?string $pluralModelLabel = 'Butir Akreditasi';

    protected static ?string $slug = 'mutu/akreditasi';

    protected static ?int $navigationSort = 66;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('akreditasi') && parent::canAccess();
    }

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('standar')->label('Standar')->required()->maxLength(100)->placeholder('mis. Standar Proses'),
            TextInput::make('kode')->label('Kode butir')->required()->maxLength(20),
            TextInput::make('uraian')->label('Uraian')->required()->maxLength(500)->columnSpanFull(),
            TextInput::make('bobot')->label('Bobot')->numeric()->integer()->minValue(1)->maxValue(20)->default(1),
            Select::make('skor')->label('Skor penilaian mandiri')->options(self::SKOR),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Seluruh pondok'),
            TextInput::make('catatan')->label('Catatan')->maxLength(500),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('bukti'))
            ->emptyStateIcon(Heroicon::OutlinedShieldCheck)
            ->emptyStateHeading('Belum ada butir akreditasi')
            ->columns([
                TextColumn::make('kode')->label('Kode')->searchable()->extraAttributes(['class' => 'nq-kode']),
                TextColumn::make('standar')->label('Standar')->searchable(),
                TextColumn::make('uraian')->label('Uraian')->wrap()->limit(120),
                TextColumn::make('skor')->label('Skor')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->placeholder('—')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : $state.' / 4'),
                TextColumn::make('bukti_count')->label('Bukti')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
            ])
            ->headerActions([
                Action::make('tambah')->label('Butir baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('mutu.akreditasi'))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanButirAkreditasi::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('bukti')->label('Lampirkan bukti')->icon(Heroicon::OutlinedPaperClip)->visible(fn (): bool => Aksi::bisa('mutu.akreditasi'))
                    ->schema([
                        TextInput::make('keterangan')->label('Keterangan bukti')->required()->maxLength(255),
                        Select::make('dokumen_resmi_id')->label('Dokumen dari arsip')->searchable()
                            ->options(fn (): array => DokumenResmi::query()->latest('tanggal')->limit(300)->pluck('judul', 'id')->all()),
                        TextInput::make('tautan')->label('atau Tautan')->url()->maxLength(255),
                    ])
                    ->action(fn (array $data, AkreditasiButir $record) => Aksi::modal(app(LampirkanBuktiAkreditasi::class), [...Aksi::polos($data), 'akreditasi_butir_id' => $record->id])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (): bool => Aksi::bisa('mutu.akreditasi'))
                    ->fillForm(fn (AkreditasiButir $record): array => ['standar' => $record->standar, 'kode' => $record->kode, 'uraian' => $record->uraian,
                        'bobot' => $record->bobot, 'skor' => $record->skor, 'unit_id' => $record->unit_id, 'catatan' => $record->catatan])
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data, AkreditasiButir $record) => Aksi::modal(app(SimpanButirAkreditasi::class), [...Aksi::polos($data), 'akreditasi_butir_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAkreditasiButir::route('/')];
    }
}
