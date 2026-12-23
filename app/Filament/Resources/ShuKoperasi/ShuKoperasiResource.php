<?php

namespace App\Filament\Resources\ShuKoperasi;

use App\Accounting\Rupiah;
use App\Actions\Koperasi\SahkanShu;
use App\Actions\Koperasi\SusunShu;
use App\Enums\StatusKoperasi;
use App\Filament\Resources\ShuKoperasi\Pages\ManageShuKoperasi;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\AksiKoperasi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Models\KoperasiShu;
use App\Models\Unit;
use App\Queries\Koperasi\HasilUsaha;
use App\Support\FeatureFlags;
use App\Support\Koperasi\AlokasiShu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** SHU koperasi per unit per tahun: disusun bendahara setelah tutup buku, disahkan pimpinan (D-213, D-214). */
class ShuKoperasiResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['shu_menunggu'];
    }

    protected static ?string $model = KoperasiShu::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'SHU Koperasi';

    protected static ?string $modelLabel = 'SHU koperasi';

    protected static ?string $pluralModelLabel = 'SHU Koperasi';

    protected static ?string $slug = 'keuangan/koperasi-shu';

    protected static ?int $navigationSort = 68;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && parent::canAccess();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'penyusun', 'pengesah']))
            ->emptyStateIcon(Heroicon::OutlinedChartPie)
            ->emptyStateHeading('Belum ada SHU')
            ->emptyStateDescription('Susun SHU setelah buku bulan Desember tahun itu ditutup.')
            ->columns([
                TextColumn::make('tahun')->label('Tahun')->sortable()->weight('semibold')->description(fn (KoperasiShu $r): string => $r->nomor),
                TextColumn::make('unit.nama')->label('Unit'),
                AksiKeuangan::kolomRupiah('total', 'SHU'),
                TextColumn::make('penyusun.name')->label('Penyusun')->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->description(fn (KoperasiShu $r): ?string => $r->status === StatusKoperasi::Draf ? $r->catatan : $r->pengesah?->name),
            ])
            ->headerActions([self::formulir(Action::make('susun')->label('Susun SHU')->icon(Heroicon::OutlinedPlus))
                ->visible(fn (): bool => Aksi::bisa('koperasi.shu_susun'))
                ->fillForm(fn (): array => ['tahun' => now()->year - 1, 'persen' => self::kePersen(AlokasiShu::bawaan())])])
            ->recordActions([
                Action::make('sahkan')->label('Sahkan')->icon(Heroicon::OutlinedCheckBadge)->modalWidth('2xl')
                    ->visible(fn (KoperasiShu $r): bool => self::bolehSahkan($r))
                    ->modalHeading(fn (KoperasiShu $r): string => 'Sahkan SHU '.$r->nomor)->modalContent(fn (KoperasiShu $r): View => self::rincian($r))
                    ->modalSubmitActionLabel('Sahkan dan jurnal')
                    ->action(fn (KoperasiShu $r) => Aksi::modal(app(SahkanShu::class), ['id' => $r->id, 'setujui' => true])),
                self::formulir(Action::make('susunUlang')->label('Susun ulang')->icon(Heroicon::OutlinedArrowPath))
                    ->visible(fn (KoperasiShu $r): bool => $r->status === StatusKoperasi::Draf && Aksi::bisa('koperasi.shu_susun'))
                    ->fillForm(fn (KoperasiShu $r): array => ['unit_id' => $r->unit_id, 'tahun' => $r->tahun, 'persen' => self::kePersen(array_map(fn (array $a): int => $a['bp'], $r->alokasi))]),
                ActionGroup::make([
                    AksiKoperasi::cetak('shu'),
                    Action::make('rincian')->label('Rincian')->icon(Heroicon::OutlinedEye)->modalWidth('2xl')->modalHeading(fn (KoperasiShu $r): string => 'SHU '.$r->nomor)
                        ->modalContent(fn (KoperasiShu $r): View => self::rincian($r))->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                    Action::make('kembalikan')->label('Kembalikan ke penyusun')->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn (KoperasiShu $r): bool => self::bolehSahkan($r))
                        ->schema([Textarea::make('catatan')->label('Yang perlu diperbaiki')->required()->minLength(5)->maxLength(255)])
                        ->action(fn (KoperasiShu $r, array $data) => Aksi::modal(app(SahkanShu::class), ['id' => $r->id, 'setujui' => false, 'catatan' => $data['catatan']])),
                    AksiKeuangan::ajukanVoid('koperasi_shu', fn (KoperasiShu $r): bool => $r->status === StatusKoperasi::Disahkan),
                ]),
            ]);
    }

    private static function formulir(Action $aksi): Action
    {
        return $aksi->modalWidth('2xl')->modalHeading('Susun SHU koperasi')->modalDescription('SHU dihitung dari jurnal setahun dan baru berlaku setelah disahkan orang lain.')
            ->schema([
                Grid::make(2)->schema([
                    Select::make('unit_id')->label('Unit')->options(fn (): array => Unit::query()->orderBy('nama')->pluck('nama', 'id')->all())->required()->live(),
                    TextInput::make('tahun')->label('Tahun buku')->integer()->minValue(2000)->maxValue(fn (): int => now()->year)->required()->live(onBlur: true),
                ]),
                Text::make(fn (Get $get): string => self::pratinjau((int) $get('unit_id'), (int) $get('tahun'))),
                Grid::make(['default' => 2, 'sm' => 4])->schema(array_map(
                    fn (string $k): TextInput => TextInput::make('persen.'.$k)->label(AlokasiShu::POS[$k]['nama'])->numeric()->step(0.01)->minValue(0)->maxValue(100)->suffix('%')->required()
                        ->extraInputAttributes(['class' => 'nq-angka', 'style' => 'text-align:right', 'inputmode' => 'decimal'])->live(onBlur: true),
                    array_keys(AlokasiShu::POS),
                )),
                Text::make(fn (Get $get): string => 'Jumlah alokasi: '.AlokasiShu::persen(array_sum(self::keBp((array) $get('persen')))).' dari 100%.'),
                Textarea::make('catatan')->label('Catatan')->rows(2)->maxLength(255),
            ])
            ->modalSubmitActionLabel('Ajukan untuk disahkan')
            ->action(fn (array $data) => Aksi::modal(app(SusunShu::class), [...Aksi::polos(['catatan' => $data['catatan'] ?? null]), 'unit_id' => (int) $data['unit_id'], 'tahun' => (int) $data['tahun'], 'alokasi' => self::keBp($data['persen'])]));
    }

    private static function pratinjau(int $unitId, int $tahun): string
    {
        // Hanya unit dalam cakupan pengguna; pilihan yang dipalsukan tidak menampilkan angka.
        if ($tahun < 2000 || ! Unit::query()->whereKey($unitId)->exists()) {
            return 'Pilih unit dan tahun untuk melihat perhitungannya.';
        }

        return HasilUsaha::belumDitutup($tahun) ?? 'Hasil usaha '.$tahun.': '.Rupiah::format(HasilUsaha::hitung("{$tahun}-01-01", "{$tahun}-12-31", $unitId)['hasil']).'.';
    }

    /**
     * @param  array<string, mixed>  $persen
     * @return array<string, int>
     */
    private static function keBp(array $persen): array
    {
        return array_map(fn (mixed $p): int => (int) round((float) $p * 100), $persen);
    }

    /**
     * @param  array<string, int>  $bp
     * @return array<string, float>
     */
    private static function kePersen(array $bp): array
    {
        return array_map(fn (int $b): float => $b / 100, $bp);
    }

    private static function bolehSahkan(KoperasiShu $r): bool
    {
        return $r->status === StatusKoperasi::Diajukan && Aksi::bisa('koperasi.shu_sahkan') && ! in_array(auth()->id(), [$r->created_by, $r->disusun_oleh], true);
    }

    private static function rincian(KoperasiShu $r): View
    {
        $k = $r->komponen;
        $tanpaUnit = HasilUsaha::pendapatanTanpaUnit("{$r->tahun}-01-01", "{$r->tahun}-12-31");

        return view('filament.keuangan.dampak', [
            'ringkasan' => [
                ['Pendapatan koperasi dan laundry', Rupiah::format($k['pendapatan']), true], ['Harga pokok penjualan', Rupiah::format(-$k['hpp']), true],
                ['Selisih persediaan', Rupiah::format(-$k['selisih_persediaan']), true], ['Selisih kas shift', Rupiah::format(-$k['selisih_kas']), true],
                ['Beban operasional', Rupiah::format(-$k['beban_operasional']), true], ['SHU '.$r->tahun, Rupiah::format($r->total), true],
                ...array_map(fn (string $p): array => [AlokasiShu::POS[$p]['nama'].' ('.AlokasiShu::persen($r->alokasi[$p]['bp']).')', Rupiah::format($r->alokasi[$p]['nominal']), true], array_keys(AlokasiShu::POS)),
                ['Sisa pembulatan (ke cadangan usaha)', Rupiah::format($r->sisa_pembulatan), true],
            ],
            'dampak' => $r->status === StatusKoperasi::Diajukan ? ['Aset neto tanpa pembatasan dipindahkan ke empat pos di atas; totalnya tidak berubah.', 'Angka SHU dikunci dan dokumennya bisa dicetak.'] : [],
            'peringatan' => $tanpaUnit === 0 ? [] : ['Pendapatan '.Rupiah::format($tanpaUnit).' dari outlet tanpa unit tidak termasuk SHU ini.'],
            'catatan' => $r->catatan,
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageShuKoperasi::route('/')];
    }
}
