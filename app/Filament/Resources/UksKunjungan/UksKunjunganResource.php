<?php

namespace App\Filament\Resources\UksKunjungan;

use App\Actions\Uks\CatatKunjunganUks;
use App\Actions\Uks\SelesaikanKunjunganUks;
use App\Enums\KondisiPulangUks;
use App\Filament\Resources\UksKunjungan\Pages\ManageUksKunjungan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\UksKunjungan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Kunjungan UKS/Poskestren (SPEC §6.7): keluhan, tindakan, obat, kondisi pulang. "Dijemput wali" dan
 * "dirujuk RS" = prioritas (ditandai merah + ikon). Data medis terenkripsi & disamarkan di audit (D-069).
 */
class UksKunjunganResource extends Resource
{
    protected static ?string $model = UksKunjungan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'UKS';

    protected static ?string $modelLabel = 'kunjungan UKS';

    protected static ?string $pluralModelLabel = 'Kunjungan UKS';

    protected static ?string $slug = 'uks';

    protected static ?int $navigationSort = 80;

    public static function getNavigationBadge(): ?string
    {
        $n = UksKunjungan::query()->whereNull('waktu_selesai')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return UksKunjungan::query()->whereNull('waktu_selesai')->where('prioritas', true)->exists() ? 'danger' : 'info';
    }

    /** @return list<Field|Component> */
    private static function isianPulang(bool $wajib = false): array
    {
        return [
            Select::make('kondisi_pulang')->label('Kondisi pulang')->options(KondisiPulangUks::class)->required($wajib)->live(),
            TextInput::make('rujukan_ke')->label('Dirujuk ke')->maxLength(150)
                ->visible(fn (Get $get): bool => in_array($get('kondisi_pulang'), [KondisiPulangUks::DirujukRs, KondisiPulangUks::DirujukRs->value], true))
                ->required(fn (Get $get): bool => in_array($get('kondisi_pulang'), [KondisiPulangUks::DirujukRs, KondisiPulangUks::DirujukRs->value], true)),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedHeart)
            ->emptyStateHeading('Belum ada kunjungan UKS')
            ->emptyStateDescription('Catat setiap santri yang datang ke UKS beserta tindakan dan kondisi pulangnya.')
            ->defaultSort('waktu_datang', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri.kelas', 'petugas']))
            ->recordClasses(fn (UksKunjungan $r): ?string => $r->prioritas && $r->waktu_selesai === null ? 'nq-baris-prioritas' : null)
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (UksKunjungan $r): string => $r->santri->kelas->nama ?? ''),
                TextColumn::make('keluhan')->label('Keluhan')->state(fn (UksKunjungan $r): string => $r->keluhan)->limit(50)->wrap(),
                TextColumn::make('suhu')->label('Suhu')->alignEnd()->formatStateUsing(fn (?string $state): string => $state === null ? '—' : number_format((float) $state, 1, ',', '.').' °C')->placeholder('—'),
                TextColumn::make('waktu_datang')->label('Datang')->dateTime('d/m H:i')->sortable(),
                TextColumn::make('kondisi_pulang')->label('Kondisi pulang')->badge()->placeholder('Masih di UKS'),
                TextColumn::make('prioritas')->label('Prioritas')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Prioritas' : 'Biasa')
                    ->color(fn (bool $state): string => $state ? 'danger' : 'gray')
                    ->icon(fn (bool $state): ?Heroicon => $state ? Heroicon::OutlinedExclamationTriangle : null),
            ])
            ->filters([
                Filter::make('di_uks')->label('Masih di UKS')->query(fn (Builder $query) => $query->whereNull('waktu_selesai')),
                Filter::make('prioritas')->label('Prioritas')->query(fn (Builder $query) => $query->where('prioritas', true)),
                Filter::make('hari_ini')->label('Hari ini')->query(fn (Builder $query) => $query->whereDate('waktu_datang', today())),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat kunjungan')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('uks.catat'))
                    ->schema([
                        Pilihan::santri()->required(),
                        Grid::make(2)->schema([
                            DateTimePicker::make('waktu_datang')->label('Waktu datang')->seconds(false)->default(now())->maxDate(now()),
                            TextInput::make('suhu')->label('Suhu (°C)')->numeric()->minValue(30)->maxValue(45)->step(0.1),
                        ]),
                        Textarea::make('keluhan')->label('Keluhan')->rows(2)->required()->minLength(2)->maxLength(1000),
                        Textarea::make('tindakan_medis')->label('Tindakan')->rows(2)->maxLength(1000),
                        TextInput::make('obat')->label('Obat diberikan')->maxLength(500),
                        ...self::isianPulang(),
                        Textarea::make('catatan_medis')->label('Catatan')->rows(2)->maxLength(1000),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(CatatKunjunganUks::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('selesai')->label('Selesaikan')->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (UksKunjungan $r): bool => $r->waktu_selesai === null && Aksi::bisa('uks.catat'))
                    ->modalDescription(fn (UksKunjungan $r): string => 'Keluhan: '.$r->keluhan)
                    ->schema([
                        ...self::isianPulang(true),
                        Textarea::make('tindakan_medis')->label('Tindakan')->rows(2)->maxLength(1000),
                        TextInput::make('obat')->label('Obat diberikan')->maxLength(500),
                        Textarea::make('catatan_medis')->label('Catatan')->rows(2)->maxLength(1000),
                    ])
                    ->action(fn (UksKunjungan $r, array $data) => Aksi::modal(app(SelesaikanKunjunganUks::class), ['id' => $r->id, ...Aksi::polos($data)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUksKunjungan::route('/')];
    }
}
