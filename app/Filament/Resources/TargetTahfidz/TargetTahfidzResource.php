<?php

namespace App\Filament\Resources\TargetTahfidz;

use App\Actions\Tahfidz\AturTargetTahfidz;
use App\Filament\Resources\TargetTahfidz\Pages\ManageTargetTahfidz;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\TahfidzTarget;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Target hafalan per kelas atau per santri (target santri mengalahkan target kelas) untuk tahun ajaran aktif. */
class TargetTahfidzResource extends Resource
{
    protected static ?string $model = TahfidzTarget::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Tahfidz';

    protected static ?string $navigationLabel = 'Target Hafalan';

    protected static ?string $modelLabel = 'target hafalan';

    protected static ?string $pluralModelLabel = 'Target Hafalan';

    protected static ?string $slug = 'target-tahfidz';

    protected static ?int $navigationSort = 53;

    /** @return array<int, string> */
    private static function pilihanJuz(): array
    {
        $hasil = [];

        foreach (range(30, 1) as $j) {
            $hasil[$j] = "Juz {$j}";
        }

        return $hasil;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedFlag)
            ->emptyStateHeading('Belum ada target hafalan')
            ->emptyStateDescription('Tetapkan target per kelas; santri tertentu dapat diberi target khusus.')
            ->defaultSort('target_selesai')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri', 'kelas', 'tahunAjaran'])->whereHas('tahunAjaran', fn (Builder $q) => $q->where('is_aktif', true)))
            ->columns([
                TextColumn::make('sasaran')->label('Sasaran')
                    ->state(fn (TahfidzTarget $r): string => $r->santri !== null ? $r->santri->nama : 'Kelas '.($r->kelas->nama ?? '—'))
                    ->description(fn (TahfidzTarget $r): string => $r->santri !== null ? 'Target khusus '.mb_strtolower(istilah('santri')) : 'Target kelas'),
                TextColumn::make('juz')->label('Juz target')->state(fn (TahfidzTarget $r): string => $r->labelJuz())->wrap(),
                TextColumn::make('mulai')->label('Mulai')->date('d/m/Y'),
                TextColumn::make('target_selesai')->label('Target selesai')->date('d/m/Y')->sortable(),
                TextColumn::make('keterangan')->label('Keterangan')->placeholder('—')->limit(40)->toggleable(),
            ])
            ->headerActions([
                Action::make('tetapkan')->label('Tetapkan target')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('tahfidz.target'))
                    ->schema([
                        Radio::make('sasaran')->label('Sasaran')->options(['kelas' => 'Satu kelas', 'santri' => istilah('santri').' tertentu'])->default('kelas')->inline()->live(),
                        Select::make('kelas_id')->label('Kelas')->options(fn (): array => Pilihan::kelas())->searchable()
                            ->visible(fn (Get $get): bool => $get('sasaran') !== 'santri')->required(fn (Get $get): bool => $get('sasaran') !== 'santri'),
                        Pilihan::santri()->visible(fn (Get $get): bool => $get('sasaran') === 'santri')->required(fn (Get $get): bool => $get('sasaran') === 'santri'),
                        Select::make('juz')->label('Juz yang ditargetkan')->options(self::pilihanJuz())->multiple()->required(),
                        DatePicker::make('mulai')->label('Mulai')->default(now()->startOfMonth())->required(),
                        DatePicker::make('target_selesai')->label('Target selesai')->required()->after('mulai'),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                    ])
                    ->action(function (array $data): void {
                        $sasaran = $data['sasaran'] ?? 'kelas';
                        unset($data['sasaran']);
                        $data[$sasaran === 'santri' ? 'kelas_id' : 'santri_id'] = null;
                        $data['juz'] = array_map('intval', $data['juz'] ?? []);
                        Aksi::modal(app(AturTargetTahfidz::class), Aksi::polos($data));
                    }),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('tahfidz.target'))
                    ->fillForm(fn (TahfidzTarget $r): array => ['juz' => $r->juz, 'mulai' => $r->mulai, 'target_selesai' => $r->target_selesai, 'keterangan' => $r->keterangan])
                    ->schema([
                        Select::make('juz')->label('Juz yang ditargetkan')->options(self::pilihanJuz())->multiple()->required(),
                        DatePicker::make('mulai')->label('Mulai')->required(),
                        DatePicker::make('target_selesai')->label('Target selesai')->required()->after('mulai'),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                    ])
                    ->action(fn (TahfidzTarget $r, array $data) => Aksi::modal(app(AturTargetTahfidz::class), Aksi::polos([
                        'santri_id' => $r->santri_id, 'kelas_id' => $r->santri_id === null ? $r->kelas_id : null,
                        ...$data, 'juz' => array_map('intval', $data['juz'] ?? []),
                    ]))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTargetTahfidz::route('/')];
    }
}
