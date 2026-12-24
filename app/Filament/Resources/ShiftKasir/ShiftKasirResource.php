<?php

namespace App\Filament\Resources\ShiftKasir;

use App\Accounting\Rupiah;
use App\Actions\Keuangan\CatatOpnameKas;
use App\Actions\Koperasi\TutupShift;
use App\Actions\Koperasi\VerifikasiShift;
use App\Enums\StatusKoperasi;
use App\Filament\Pages\Keuangan\KasirKoperasi;
use App\Filament\Resources\ShiftKasir\Pages\ManageShiftKasir;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\AksiKoperasi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PilihanKeuangan;
use App\Models\KoperasiShift;
use App\Models\Outlet;
use App\Queries\Koperasi\RingkasanShift;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Shift kasir koperasi: tutup laci oleh kasir, verifikasi dan jurnal oleh orang lain (D-206). */
class ShiftKasirResource extends Resource
{
    protected static ?string $model = KoperasiShift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Shift Kasir';

    protected static ?string $modelLabel = 'shift kasir';

    protected static ?string $pluralModelLabel = 'Shift Kasir';

    protected static ?string $slug = 'keuangan/koperasi-shift';

    protected static ?int $navigationSort = 64;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && parent::canAccess();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'kasir', 'pemverifikasi']))
            ->emptyStateIcon(Heroicon::OutlinedClock)
            ->emptyStateHeading('Belum ada shift kasir')
            ->emptyStateDescription('Kasir membuka shift dari halaman Kasir Koperasi.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable()->description(fn (KoperasiShift $r): string => $r->outlet->nama),
                TextColumn::make('kasir.name')->label('Kasir')->placeholder('—'),
                TextColumn::make('dibuka_at')->label('Dibuka')->dateTime('d/m/Y H.i')->sortable()
                    ->description(fn (KoperasiShift $r): string => $r->ditutup_at === null ? 'Belum ditutup' : 'Tutup '.$r->ditutup_at->format('d/m H.i')),
                AksiKeuangan::kolomRupiah('kas_sistem', 'Seharusnya')->placeholder('—'),
                AksiKeuangan::kolomRupiah('kas_fisik', 'Uang laci')->placeholder('—'),
                TextColumn::make('selisih')->label('Selisih')->placeholder('—')->alignEnd()->extraAttributes(['class' => 'nq-ku-uang'])
                    ->formatStateUsing(fn (int $state): string => RingkasanShift::teksSelisih($state))
                    ->color(fn (?int $state): string => $state === 0 ? 'success' : 'warning')
                    ->icon(fn (?int $state): Heroicon => $state === 0 ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle)
                    ->tooltip(fn (KoperasiShift $r): ?string => $r->catatan_kasir),
                AksiKeuangan::kolomRupiah('setoran', 'Setoran')->placeholder('—'),
                TextColumn::make('status')->label('Status')->badge()->description(fn (KoperasiShift $r): ?string => $r->pemverifikasi?->name),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(collect([StatusKoperasi::Buka, StatusKoperasi::Tutup, StatusKoperasi::Diverifikasi])->mapWithKeys(fn (StatusKoperasi $s): array => [$s->value => $s->getLabel()])->all()),
                SelectFilter::make('outlet_id')->label('Outlet')->options(fn (): array => Outlet::query()->pluck('nama', 'id')->all()),
            ])
            ->headerActions([
                AksiKoperasi::ekspor('shift'),
                Action::make('kasir')->label('Buka kasir')->icon(Heroicon::OutlinedShoppingCart)
                    ->visible(fn (): bool => Aksi::bisa('koperasi.kasir'))->url(fn (): string => KasirKoperasi::getUrl()),
            ])
            ->recordActions([
                Action::make('verifikasi')->label('Verifikasi')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (KoperasiShift $r): bool => $r->status === StatusKoperasi::Tutup && Aksi::bisa('koperasi.shift_verifikasi') && ! in_array(auth()->id(), [$r->kasir_id, $r->data['ditutup_oleh'] ?? null], true))
                    ->modalHeading(fn (KoperasiShift $r): string => 'Verifikasi shift '.$r->nomor)
                    ->modalContent(fn (KoperasiShift $r): View => self::dampakVerifikasi($r))
                    ->schema([TextInput::make('catatan_verifikasi')->label('Catatan')->maxLength(255)])
                    ->modalSubmitActionLabel('Verifikasi dan jurnal')
                    ->action(fn (KoperasiShift $r, array $data) => Aksi::modal(app(VerifikasiShift::class), [...Aksi::polos($data), 'id' => $r->id])),
                ActionGroup::make([
                    AksiKoperasi::cetak('shift'),
                    self::formTutup(Action::make('tutup')->label(fn (KoperasiShift $r): string => $r->status === StatusKoperasi::Buka ? 'Tutup' : 'Hitung ulang'))
                        ->color('gray')
                        ->visible(fn (KoperasiShift $r): bool => in_array($r->status, [StatusKoperasi::Buka, StatusKoperasi::Tutup], true)
                            && ((Aksi::bisa('koperasi.kasir') && $r->kasir_id === auth()->id()) || Aksi::bisa('koperasi.shift_verifikasi')))
                        ->action(fn (KoperasiShift $r, array $data) => self::tutup($r->id, $data)),
                ]),
            ]);
    }

    /** Form hitung laci, dipakai tabel ini dan halaman kasir. */
    public static function formTutup(Action $aksi): Action
    {
        return $aksi->icon(Heroicon::OutlinedCalculator)->modalWidth('3xl')->modalHeading('Hitung uang laci')
            ->modalDescription('Hitung lembar dan keping yang ada di laci, termasuk modal awal. Angka dibekukan setelah shift ditutup.')
            ->schema([
                Grid::make(['default' => 2, 'sm' => 5])->schema(array_map(
                    fn (int $p): TextInput => TextInput::make('pecahan.'.$p)->label(Rupiah::format($p))->integer()->minValue(0)
                        ->extraInputAttributes(['class' => 'nq-angka', 'style' => 'text-align:right', 'inputmode' => 'numeric'])->live(onBlur: true),
                    CatatOpnameKas::PECAHAN,
                )),
                Text::make(fn (Get $get): string => 'Jumlah dihitung: '.Rupiah::format(self::jumlahPecahan((array) $get('pecahan')))),
                Grid::make(2)->schema([
                    PilihanKeuangan::rupiah('setoran', 'Setoran')->minValue(0)->helperText('Uang yang diserahkan. Sisanya menjadi modal shift berikutnya.')->live(onBlur: true),
                    Select::make('akun_setoran_id')->label('Disetor ke')->options(fn (): array => PilihanKeuangan::kasBank())->searchable()
                        ->required(fn (Get $get): bool => (int) $get('setoran') > 0),
                ]),
                TextInput::make('catatan_kasir')->label('Catatan')->maxLength(255)->helperText('Wajib diisi bila uang laci berbeda dari yang seharusnya.'),
            ])
            ->modalSubmitActionLabel('Tutup shift');
    }

    /** @param  array<string, mixed>  $data */
    public static function tutup(int $id, array $data): void
    {
        Aksi::modal(app(TutupShift::class), [
            'id' => $id, 'pecahan' => array_map(intval(...), array_filter((array) ($data['pecahan'] ?? []), fn (mixed $v): bool => (int) $v > 0)), 'kas_fisik' => self::jumlahPecahan((array) ($data['pecahan'] ?? [])),
            'setoran' => (int) ($data['setoran'] ?? 0), ...Aksi::polos(['akun_setoran_id' => $data['akun_setoran_id'] ?? null, 'catatan_kasir' => $data['catatan_kasir'] ?? null]),
        ]);
    }

    /** @param  array<int|string, mixed>  $pecahan */
    private static function jumlahPecahan(array $pecahan): int
    {
        return (int) collect($pecahan)->map(fn (mixed $lembar, int|string $nominal): int => (int) $nominal * max(0, (int) $lembar))->sum();
    }

    private static function dampakVerifikasi(KoperasiShift $s): View
    {
        $r = RingkasanShift::hitung($s);
        $dampak = [];

        if ((int) $s->selisih !== 0) {
            $dampak[] = RingkasanShift::teksSelisih((int) $s->selisih).' dijurnal ke Beban Selisih Kas.';
        }

        if ((int) $s->setoran > 0) {
            $dampak[] = 'Setoran '.Rupiah::format((int) $s->setoran).' pindah dari kas outlet ke '.($s->akunSetoran->nama ?? '—').'.';
        }

        return view('filament.keuangan.dampak', [
            'ringkasan' => [
                ['Kasir', $s->kasir->name ?? '—'], ['Modal awal', Rupiah::format($s->modal_awal), true], ['Penjualan tunai ('.$r['tunai_n'].')', Rupiah::format($r['tunai']), true],
                ['Pengembalian tunai', Rupiah::format($r['kembali']), true], ['Kas seharusnya', Rupiah::format((int) $s->kas_sistem), true], ['Uang laci', Rupiah::format((int) $s->kas_fisik), true],
                ['Selisih', RingkasanShift::teksSelisih((int) $s->selisih), true], ['Penjualan saldo ('.$r['saldo_n'].')', Rupiah::format($r['saldo']), true],
                ['Penjualan saldo pegawai ('.$r['saldo_pegawai_n'].')', Rupiah::format($r['saldo_pegawai']), true],
            ],
            'dampak' => [...$dampak, 'Angka shift dikunci dan tidak bisa diubah lagi.'],
            'peringatan' => (int) $s->selisih === 0 ? [] : ['Catatan kasir: '.($s->catatan_kasir ?? '—')],
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageShiftKasir::route('/')];
    }
}
