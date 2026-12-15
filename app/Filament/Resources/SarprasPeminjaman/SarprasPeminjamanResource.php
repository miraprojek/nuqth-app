<?php

namespace App\Filament\Resources\SarprasPeminjaman;

use App\Actions\Sarpras\AjukanPeminjamanSarpras;
use App\Actions\Sarpras\PutuskanPeminjamanSarpras;
use App\Enums\StatusLayanan;
use App\Filament\Resources\SarprasPeminjaman\Pages\ManageSarprasPeminjaman;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Inventaris;
use App\Models\SarprasPeminjaman;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Peminjaman ruang/barang (SPEC §6.14): ajukan → disetujui/ditolak → diserahkan → dikembalikan; cek bentrok jadwal. */
class SarprasPeminjamanResource extends Resource
{
    protected static ?string $model = SarprasPeminjaman::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Peminjaman Sarpras';

    protected static ?string $modelLabel = 'peminjaman';

    protected static ?string $pluralModelLabel = 'Peminjaman Sarpras';

    protected static ?string $slug = 'sarpras/peminjaman';

    protected static ?int $navigationSort = 84;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('sarpras.view') || Aksi::bisa('sarpras.pinjam');
    }

    /** @param  list<StatusLayanan>  $status */
    private static function putuskan(string $aksi, string $label, Heroicon $ikon, array $status, string $warna = 'primary', bool $catatan = false): Action
    {
        return Action::make($aksi)->label($label)->icon($ikon)->color($warna)
            ->visible(fn (SarprasPeminjaman $r): bool => in_array($r->status, $status, true)
                && ($aksi === 'batalkan' ? $r->peminjam_id === auth()->id() || Aksi::bisa('sarpras.kelola') : Aksi::bisa('sarpras.kelola')))
            ->requiresConfirmation()
            ->schema($catatan ? [Textarea::make('catatan')->label('Catatan')->required($aksi === 'tolak')->maxLength(255)] : [])
            ->action(fn (array $data, SarprasPeminjaman $r) => Aksi::modal(app(PutuskanPeminjamanSarpras::class),
                ['sarpras_peminjaman_id' => $r->id, 'aksi' => $aksi, 'catatan' => $data['catatan'] ?? null]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('mulai', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['peminjam', 'ruang', 'inventaris'])
                ->when(! Aksi::bisa('sarpras.view'), fn (Builder $w) => $w->where('peminjam_id', auth()->id())))
            ->emptyStateIcon(Heroicon::OutlinedCalendarDays)
            ->emptyStateHeading('Belum ada peminjaman')
            ->columns([
                TextColumn::make('objek')->label('Ruang/barang')->wrap()
                    ->state(fn (SarprasPeminjaman $r): string => $r->ruang->nama ?? ($r->inventaris ? "{$r->inventaris->nama} ×{$r->jumlah}" : '—')),
                TextColumn::make('peminjam.name')->label('Peminjam'),
                TextColumn::make('mulai')->label('Mulai')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('selesai')->label('Selesai')->dateTime('d/m/Y H:i'),
                TextColumn::make('keperluan')->label('Keperluan')->wrap()->limit(60),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusLayanan::class)])
            ->headerActions([
                Action::make('ajukan')->label('Ajukan peminjaman')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('sarpras.pinjam'))
                    ->schema([Grid::make(2)->schema([
                        Select::make('ruang_id')->label('Ruang')->searchable()->options(fn (): array => Pilihan::ruang()),
                        Select::make('inventaris_id')->label('atau Barang')->searchable()
                            ->options(fn (): array => Inventaris::query()->where('bisa_dipinjam', true)->orderBy('nama')->get()->mapWithKeys(fn (Inventaris $i): array => [$i->id => "{$i->kode} · {$i->nama}"])->all()),
                        TextInput::make('jumlah')->label('Jumlah barang')->numeric()->minValue(1)->default(1),
                        TextInput::make('keperluan')->label('Keperluan')->required()->maxLength(255),
                        DateTimePicker::make('mulai')->label('Mulai')->seconds(false)->native(false)->required()->minDate(today()),
                        DateTimePicker::make('selesai')->label('Selesai')->seconds(false)->native(false)->required()->after('mulai'),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(AjukanPeminjamanSarpras::class), [...Aksi::polos($data), 'jumlah' => (int) ($data['jumlah'] ?? 1)], 'Pengajuan terkirim')),
            ])
            ->recordActions([ActionGroup::make([
                self::putuskan('setujui', 'Setujui', Heroicon::OutlinedCheckCircle, [StatusLayanan::Diajukan], catatan: true),
                self::putuskan('tolak', 'Tolak', Heroicon::OutlinedXCircle, [StatusLayanan::Diajukan], 'danger', true),
                self::putuskan('serahkan', 'Serahkan', Heroicon::OutlinedArrowUpTray, [StatusLayanan::Disetujui]),
                self::putuskan('kembalikan', 'Dikembalikan', Heroicon::OutlinedArrowDownTray, [StatusLayanan::Dipinjam], catatan: true),
                self::putuskan('batalkan', 'Batalkan', Heroicon::OutlinedNoSymbol, [StatusLayanan::Diajukan, StatusLayanan::Disetujui], 'gray'),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSarprasPeminjaman::route('/')];
    }
}
