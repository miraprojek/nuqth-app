<?php

namespace App\Filament\Resources\KejadianAsrama;

use App\Actions\Asrama\CatatKejadianAsrama;
use App\Actions\Asrama\TindakLanjutKejadianAsrama;
use App\Enums\JenisKejadianAsrama;
use App\Enums\TingkatPelanggaran;
use App\Filament\Resources\Kamar\KamarResource;
use App\Filament\Resources\KejadianAsrama\Pages\ManageKejadianAsrama;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Kamar;
use App\Models\KejadianAsrama;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Buku kejadian asrama: kesehatan, keamanan, kerusakan, perilaku; dapat diteruskan menjadi kasus BK. */
class KejadianAsramaResource extends Resource
{
    protected static ?string $model = KejadianAsrama::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Asrama';

    protected static ?string $navigationLabel = 'Kejadian Asrama';

    protected static ?string $modelLabel = 'kejadian asrama';

    protected static ?string $pluralModelLabel = 'Kejadian Asrama';

    protected static ?string $slug = 'kejadian-asrama';

    protected static ?int $navigationSort = 63;

    public static function getNavigationBadge(): ?string
    {
        $n = KejadianAsrama::query()->where('status', 'terbuka')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedExclamationTriangle)
            ->emptyStateHeading('Belum ada kejadian tercatat')
            ->emptyStateDescription('Catat kejadian di asrama agar dapat ditindaklanjuti dan dilacak.')
            ->defaultSort('waktu', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['gedung', 'kamar', 'pelapor']))
            ->columns([
                TextColumn::make('judul')->label('Kejadian')->searchable()->wrap()
                    ->description(fn (KejadianAsrama $r): string => $r->gedung->nama.($r->kamar ? ' · '.$r->kamar->nama : '')),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('tingkat')->label('Tingkat')->badge(),
                TextColumn::make('waktu')->label('Waktu')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'selesai' ? 'Selesai' : 'Terbuka')
                    ->color(fn (string $state): string => $state === 'selesai' ? 'success' : 'warning')
                    ->icon(fn (string $state): Heroicon => $state === 'selesai' ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedClock),
                TextColumn::make('kasus_bk_id')->label('Kasus BK')->formatStateUsing(fn (?int $state): string => $state ? 'Diteruskan' : '')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(['terbuka' => 'Terbuka', 'selesai' => 'Selesai']),
                SelectFilter::make('jenis')->label('Jenis')->options(JenisKejadianAsrama::class),
                SelectFilter::make('asrama_gedung_id')->label('Gedung')->options(fn (): array => KamarResource::pilihanGedung()),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat kejadian')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('asrama.kejadian'))
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('asrama_gedung_id')->label('Gedung')->options(fn (): array => KamarResource::pilihanGedung())->required()->live(),
                            Select::make('kamar_id')->label('Kamar')
                                ->options(fn (Get $get): array => Kamar::query()->where('asrama_gedung_id', (int) $get('asrama_gedung_id'))->orderBy('nama')->pluck('nama', 'id')->all()),
                            Select::make('jenis')->label('Jenis')->options(JenisKejadianAsrama::class)->required(),
                            Select::make('tingkat')->label('Tingkat')->options(TingkatPelanggaran::class)->default(TingkatPelanggaran::Ringan->value)->required(),
                        ]),
                        TextInput::make('judul')->label('Judul singkat')->required()->maxLength(150),
                        DateTimePicker::make('waktu')->label('Waktu kejadian')->seconds(false)->default(now())->maxDate(now()),
                        Textarea::make('uraian')->label('Uraian')->rows(3)->required()->minLength(5)->maxLength(3000),
                        Pilihan::santri('santri_ids', true, istilah('santri').' terlibat'),
                        Textarea::make('tindakan')->label('Tindakan awal')->rows(2)->maxLength(1000),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(CatatKejadianAsrama::class), Aksi::polos([...$data, 'santri_ids' => array_map('intval', $data['santri_ids'] ?? [])]))),
            ])
            ->recordActions([
                Action::make('tindak')->label('Tindak lanjut')->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->visible(fn (KejadianAsrama $r): bool => $r->status !== 'selesai' && Aksi::bisa('asrama.kejadian'))
                    ->modalDescription(fn (KejadianAsrama $r): string => $r->uraian)
                    ->schema([
                        Textarea::make('tindakan')->label('Tindakan')->rows(3)->required()->minLength(3)->maxLength(1000),
                        Radio::make('status')->label('Status')->options(['terbuka' => 'Masih terbuka', 'selesai' => 'Selesai'])->default('selesai')->inline()->required(),
                        Toggle::make('teruskan_bk')->label('Teruskan ke Bimbingan Konseling (buka kasus BK)'),
                    ])
                    ->action(fn (KejadianAsrama $r, array $data) => Aksi::modal(app(TindakLanjutKejadianAsrama::class), ['id' => $r->id, ...$data])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageKejadianAsrama::route('/')];
    }
}
