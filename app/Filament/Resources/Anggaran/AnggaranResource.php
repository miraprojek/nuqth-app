<?php

namespace App\Filament\Resources\Anggaran;

use App\Accounting\DanaBos;
use App\Actions\Keuangan\SahkanAnggaran;
use App\Actions\Keuangan\SimpanAnggaran;
use App\Enums\StatusDokumen;
use App\Filament\Resources\Anggaran\Pages\ManageAnggaran;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Anggaran;
use App\Queries\Keuangan\BukuKas;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Anggaran RAPBS & RKAS BOS (SPEC §6.11, D-088): disusun bendahara, disahkan Mudir, realisasi dibaca dari jurnal.
 */
class AnggaranResource extends Resource
{
    protected static ?string $model = Anggaran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Anggaran (RAPBS/RKAS)';

    protected static ?string $modelLabel = 'anggaran';

    protected static ?string $pluralModelLabel = 'Anggaran';

    protected static ?string $slug = 'keuangan/anggaran';

    protected static ?int $navigationSort = 55;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tahun', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->withSum('baris', 'jumlah')->with('unit'))
            ->emptyStateIcon(Heroicon::OutlinedChartPie)
            ->emptyStateHeading('Belum ada anggaran')
            ->emptyStateDescription('Susun RAPBS tahunan; RKAS BOS tersedia bila modul Dana BOS aktif.')
            ->columns([
                TextColumn::make('tahun')->label('Tahun')->sortable(),
                TextColumn::make('nama')->label('Nama')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray')->formatStateUsing(fn (string $state): string => $state === 'rkas_bos' ? 'RKAS BOS' : 'RAPBS'),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Yayasan'),
                AksiKeuangan::kolomRupiah('pagu_pendapatan', 'Pagu'),
                AksiKeuangan::kolomRupiah('baris_sum_jumlah', 'Total belanja'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->headerActions([
                Action::make('susun')->label('Susun anggaran')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('anggaran.kelola'))
                    ->modalWidth('5xl')
                    ->schema(self::formulir())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanAnggaran::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('realisasi')->label('Realisasi')->icon(Heroicon::OutlinedPresentationChartBar)->color('gray')
                    ->modalHeading(fn (Anggaran $r): string => "Realisasi {$r->nama}")
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (Anggaran $r): View => view('filament.keuangan.realisasi-anggaran', ['baris' => BukuKas::realisasiAnggaran($r)])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (Anggaran $r): bool => Aksi::bisa('anggaran.kelola') && $r->status === StatusDokumen::Draf)
                    ->modalWidth('5xl')
                    ->fillForm(fn (Anggaran $r): array => [...$r->only(['unit_id', 'tahun', 'jenis', 'nama', 'pagu_pendapatan']),
                        'baris' => $r->baris()->get(['akun_id', 'uraian', 'komponen_bos', 'jumlah'])->toArray()])
                    ->schema(self::formulir())
                    ->action(fn (Anggaran $r, array $data) => Aksi::modal(app(SimpanAnggaran::class), [...self::input($data), 'id' => $r->id])),
                Action::make('sahkan')->label('Sahkan')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn (Anggaran $r): bool => Aksi::bisa('anggaran.sahkan') && $r->status === StatusDokumen::Draf)
                    ->requiresConfirmation()->modalDescription('Anggaran yang disahkan terkunci dan menjadi acuan realisasi.')
                    ->action(fn (Anggaran $r) => Aksi::modal(app(SahkanAnggaran::class), ['id' => $r->id])),
            ]);
    }

    /** @return list<Grid|Repeater> */
    private static function formulir(): array
    {
        $bos = fn (Get $get): bool => $get('jenis') === 'rkas_bos';

        return [
            Grid::make(4)->schema([
                TextInput::make('tahun')->label('Tahun')->integer()->default(now()->year)->required(),
                Select::make('jenis')->label('Jenis')->live()->required()->default('rapbs')
                    ->options(fn (): array => ['rapbs' => 'RAPBS'] + (app(FeatureFlags::class)->enabled('bos') ? ['rkas_bos' => 'RKAS BOS'] : [])),
                Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
                PilihanKeuangan::rupiah('pagu_pendapatan', 'Pagu BOS setahun')->visible($bos)->required($bos),
                TextInput::make('nama')->label('Nama')->required()->maxLength(150)->columnSpanFull(),
            ]),
            Repeater::make('baris')->label('Baris anggaran')->minItems(1)->defaultItems(1)->columns(4)->schema([
                Select::make('akun_id')->label('Akun')->options(fn (): array => PilihanKeuangan::akun(denganKas: false))->searchable()->required(),
                TextInput::make('uraian')->label('Uraian')->required()->maxLength(255),
                Select::make('komponen_bos')->label('Komponen BOS')->options(DanaBos::KOMPONEN)
                    ->visible(fn (Get $get): bool => $get('../../jenis') === 'rkas_bos')->required(fn (Get $get): bool => $get('../../jenis') === 'rkas_bos'),
                PilihanKeuangan::rupiah('jumlah')->required()->minValue(0),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $input = Aksi::polos($data);
        $input['tahun'] = (int) $data['tahun'];
        $input['pagu_pendapatan'] = (int) ($data['pagu_pendapatan'] ?? 0);
        $input['baris'] = array_map(fn (array $b): array => [...array_filter($b, fn ($v) => $v !== null && $v !== ''), 'jumlah' => (int) $b['jumlah']], array_values($data['baris'] ?? []));

        return $input;
    }

    public static function getPages(): array
    {
        return ['index' => ManageAnggaran::route('/')];
    }
}
