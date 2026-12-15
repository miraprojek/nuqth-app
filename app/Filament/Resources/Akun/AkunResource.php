<?php

namespace App\Filament\Resources\Akun;

use App\Accounting\Rupiah;
use App\Actions\Keuangan\SimpanAkun;
use App\Actions\Keuangan\SimpanSaldoAwal;
use App\Enums\Dana;
use App\Enums\SumberJurnal;
use App\Enums\TipeAkun;
use App\Filament\Resources\Akun\Pages\ManageAkun;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Akun;
use App\Models\Jurnal;
use App\Queries\Keuangan\SaldoAkun;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Bagan Akun ISAK 35 (SPEC §7.6): aset, liabilitas, aset neto tanpa/dengan pembatasan, pendapatan, beban.
 * Akun header hanya pengelompokan; posting hanya ke akun rinci. Saldo awal diposting sekali lewat jurnal saldo awal.
 */
class AkunResource extends Resource
{
    protected static ?string $model = Akun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Bagan Akun';

    protected static ?string $modelLabel = 'akun';

    protected static ?string $pluralModelLabel = 'Bagan Akun (ISAK 35)';

    protected static ?string $slug = 'keuangan/bagan-akun';

    protected static ?int $navigationSort = 90;

    /** @return list<Component|Field> */
    public static function isian(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('kode')->label('Kode')->required()->maxLength(20)->regex('/^[0-9.]+$/')->helperText('Angka bertingkat, mis. 5208.'),
                TextInput::make('nama')->label('Nama akun')->required()->maxLength(150),
                Select::make('tipe')->label('Tipe')->options(TipeAkun::class)->required()->live(),
                Select::make('parent_id')->label('Induk (header)')->options(fn (): array => PilihanKeuangan::header())->searchable(),
                Select::make('normal_balance')->label('Saldo normal')->options(['debit' => 'Debit', 'kredit' => 'Kredit'])->placeholder('Ikuti tipe'),
                Select::make('kelompok_arus_kas')->label('Kelompok arus kas')->options(['operasi' => 'Operasi', 'investasi' => 'Investasi', 'pendanaan' => 'Pendanaan'])->placeholder('Operasi (bawaan)'),
                Select::make('jenis_kas')->label('Akun kas/bank')->options(['tunai' => 'Kas tunai', 'bank' => 'Rekening bank'])->placeholder('Bukan kas/bank')
                    ->visible(fn (Get $get): bool => in_array($get('tipe'), [TipeAkun::Aset, TipeAkun::Aset->value], true)),
                TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                Toggle::make('is_header')->label('Akun header (pengelompokan)'),
                Toggle::make('is_aktif')->label('Aktif')->default(true),
            ]),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode')
            ->paginated([50, 100, 'all'])->defaultPaginationPageOption(100)
            ->emptyStateHeading('Bagan akun belum ada')
            ->emptyStateDescription('Jalankan seeder produksi untuk memasang COA bawaan ISAK 35.')
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->searchable()->sortable(),
                TextColumn::make('nama')->label('Nama akun')->searchable()
                    ->weight(fn (Akun $r): string => $r->is_header ? 'bold' : 'normal')
                    ->extraAttributes(fn (Akun $r): array => ['style' => 'padding-left:'.(max(0, strlen($r->kode) - 1) * 0.5).'rem'])
                    ->description(fn (Akun $r): ?string => $r->kode_sistem !== null ? 'Akun sistem' : null),
                TextColumn::make('tipe')->label('Tipe')->badge()->color('gray'),
                TextColumn::make('normal_balance')->label('Normal')->formatStateUsing(fn (string $state): string => ucfirst($state)),
                TextColumn::make('saldo')->label('Saldo')->alignEnd()->extraAttributes(['class' => 'nq-ku-uang'])
                    ->state(fn (Akun $r): ?string => $r->is_header ? null : Rupiah::format(SaldoAkun::saldo($r)))->placeholder(''),
                IconColumn::make('is_kas_bank')->label('Kas/bank')->boolean()->trueIcon(Heroicon::OutlinedBanknotes)->falseIcon(Heroicon::OutlinedMinus)->falseColor('gray'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('tipe')->label('Tipe')->options(TipeAkun::class),
                SelectFilter::make('is_header')->label('Jenis')->options([0 => 'Akun rinci', 1 => 'Header']),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah akun')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('keuangan.akun'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanAkun::class), Aksi::polos($data) + ['is_header' => (bool) ($data['is_header'] ?? false), 'is_aktif' => (bool) ($data['is_aktif'] ?? true)])),
                self::aksiSaldoAwal(),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => Aksi::bisa('keuangan.akun'))
                    ->fillForm(fn (Akun $r): array => $r->only(['kode', 'nama', 'tipe', 'parent_id', 'normal_balance', 'kelompok_arus_kas', 'jenis_kas', 'keterangan', 'is_header', 'is_aktif']))
                    ->schema(self::isian())
                    ->action(fn (Akun $r, array $data) => Aksi::modal(app(SimpanAkun::class), ['id' => $r->id, ...Aksi::polos($data), 'is_header' => (bool) ($data['is_header'] ?? false), 'is_aktif' => (bool) ($data['is_aktif'] ?? false)])),
            ]);
    }

    /** Saldo awal pembukuan: sekali saja, R3 (tidak dapat dijalankan agen). */
    public static function aksiSaldoAwal(): Action
    {
        return Action::make('saldoAwal')->label('Saldo awal')->icon(Heroicon::OutlinedFlag)->color('gray')
            ->visible(fn (): bool => Aksi::bisa('keuangan.akun') && ! Jurnal::query()->where('sumber', SumberJurnal::SaldoAwal->value)->where('status', 'posted')->exists())
            ->modalHeading('Saldo awal pembukuan')
            ->modalDescription('Isi saldo per akun pada tanggal mulai pembukuan (positif = saldo normal). Selisih dapat diseimbangkan otomatis ke Aset Neto. Hanya sekali; koreksi lewat jurnal umum.')
            ->modalWidth('4xl')
            ->schema([
                DatePicker::make('tanggal')->label('Tanggal saldo awal')->required()->default(now()->startOfYear()->toDateString())->native(false)->displayFormat('d/m/Y'),
                Repeater::make('baris')->label('Saldo per akun')->minItems(1)->defaultItems(2)->columns(3)->schema([
                    Select::make('akun_id')->label('Akun')->options(fn (): array => PilihanKeuangan::akun())->searchable()->required()->columnSpan(1),
                    PilihanKeuangan::rupiah('saldo', 'Saldo')->required(),
                    Select::make('dana')->label('Dana')->options(Dana::class)->placeholder('Tanpa pembatasan'),
                ]),
                Toggle::make('seimbangkan')->label('Seimbangkan selisih ke Aset Neto per dana')->default(true),
            ])
            ->modalSubmitActionLabel('Posting saldo awal')
            ->action(fn (array $data) => Aksi::modal(app(SimpanSaldoAwal::class), [
                'tanggal' => $data['tanggal'],
                'baris' => array_values(array_map(fn (array $b): array => Aksi::polos($b) + ['saldo' => (int) ($b['saldo'] ?? 0)], $data['baris'] ?? [])),
                'seimbangkan' => (bool) ($data['seimbangkan'] ?? false),
            ]));
    }

    public static function getPages(): array
    {
        return ['index' => ManageAkun::route('/')];
    }
}
