<?php

namespace App\Filament\Resources\PenilaianKinerja;

use App\Actions\Kinerja\SimpanPenilaianKinerja;
use App\Filament\Resources\PenilaianKinerja\Pages\ManagePenilaianKinerja;
use App\Filament\Resources\Supervisi\SupervisiResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\PenilaianKinerja;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Penilaian Kinerja Guru / Kepala Sekolah (PKG/PKKS) — modul opsional, feature flag `pkg` (SPEC §6.8). */
class PenilaianKinerjaResource extends Resource
{
    protected static ?string $model = PenilaianKinerja::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'PKG / PKKS';

    protected static ?string $modelLabel = 'penilaian kinerja';

    protected static ?string $pluralModelLabel = 'Penilaian Kinerja (PKG/PKKS)';

    protected static ?string $slug = 'kinerja/pkg';

    protected static ?int $navigationSort = 45;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('pkg') && parent::canAccess();
    }

    /** @return array<string, string> */
    private static function kompetensi(string $jenis): array
    {
        $daftar = $jenis === 'pkks' ? SimpanPenilaianKinerja::KOMPETENSI_PKKS : SimpanPenilaianKinerja::KOMPETENSI_PKG;

        return array_combine($daftar, $daftar);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tahun', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pegawai.user', 'penilai']))
            ->emptyStateIcon(Heroicon::OutlinedStar)
            ->emptyStateHeading('Belum ada penilaian kinerja')
            ->columns([
                TextColumn::make('tahun')->label('Tahun')->sortable()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('pegawai.user.name')->label('Pegawai')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->formatStateUsing(fn (string $state): string => strtoupper($state)),
                TextColumn::make('nilai')->label('Nilai')->alignEnd()->extraAttributes(['class' => 'nq-angka'])
                    ->formatStateUsing(fn (string $state): string => number_format((float) $state, 1, ',', '.')),
                TextColumn::make('predikat')->label('Predikat'),
                TextColumn::make('penilai.name')->label('Penilai')->placeholder('—'),
            ])
            ->headerActions([
                Action::make('nilai')->label('Penilaian baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('kinerja.pkg'))
                    ->schema([
                        Select::make('pegawai_id')->label('Pegawai')->options(fn (): array => Pilihan::pegawai(false))->searchable()->required(),
                        Select::make('jenis')->label('Jenis')->options(['pkg' => 'PKG (guru/ustadz)', 'pkks' => 'PKKS (kepala sekolah)'])->required()->default('pkg')->live(),
                        TextInput::make('tahun')->label('Tahun')->numeric()->integer()->required()->default((int) date('Y')),
                        ...array_map(fn (string $k): Select => Select::make('kompetensi.'.$k)->label($k)->options(SupervisiResource::SKALA)->required()
                            ->visible(fn (Get $get): bool => in_array($k, array_keys(self::kompetensi((string) ($get('jenis') ?? 'pkg'))), true)),
                            array_values(array_unique([...SimpanPenilaianKinerja::KOMPETENSI_PKG, ...SimpanPenilaianKinerja::KOMPETENSI_PKKS]))),
                        Textarea::make('catatan')->label('Catatan')->rows(2)->maxLength(2000),
                    ])
                    ->action(function (array $data) {
                        $kompetensi = array_intersect_key((array) ($data['kompetensi'] ?? []), self::kompetensi((string) $data['jenis']));

                        return Aksi::modal(app(SimpanPenilaianKinerja::class), [...Aksi::polos($data), 'kompetensi' => array_map('intval', $kompetensi)]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePenilaianKinerja::route('/')];
    }
}
