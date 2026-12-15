<?php

namespace App\Filament\Resources\BukuTamu;

use App\Actions\Komunikasi\BukuTamu\CatatTamu;
use App\Actions\Komunikasi\BukuTamu\CatatTamuKeluar;
use App\Filament\Resources\BukuTamu\Pages\ManageBukuTamu;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\BukuTamu;
use App\Support\Masker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Buku tamu (SPEC §6.12): diisi di kiosk tablet (/buku-tamu/kiosk) atau oleh petugas; catat jam keluar. */
class BukuTamuResource extends Resource
{
    protected static ?string $model = BukuTamu::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Buku Tamu';

    protected static ?string $modelLabel = 'tamu';

    protected static ?string $pluralModelLabel = 'Buku Tamu';

    protected static ?string $slug = 'layanan/buku-tamu';

    protected static ?int $navigationSort = 79;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('masuk_pada', 'desc')
            ->poll('30s')
            ->emptyStateIcon(Heroicon::OutlinedIdentification)
            ->emptyStateHeading('Belum ada tamu')
            ->emptyStateDescription('Pasang tablet kiosk Buku Tamu dari menu Perangkat Absen agar tamu mengisi sendiri.')
            ->columns([
                TextColumn::make('masuk_pada')->label('Masuk')->dateTime('d/m H:i')->sortable(),
                TextColumn::make('nama')->label('Nama')->searchable()->description(fn (BukuTamu $r): ?string => $r->instansi),
                TextColumn::make('phone')->label('HP')->fontFamily('mono')->formatStateUsing(fn (?string $state): string => $state ? (string) Masker::phone($state) : '—'),
                TextColumn::make('keperluan')->label('Keperluan')->wrap()->description(fn (BukuTamu $r): ?string => $r->bertemu ? 'Bertemu: '.$r->bertemu : null),
                TextColumn::make('jumlah_orang')->label('Orang')->extraAttributes(['class' => 'nq-angka'])->alignEnd(),
                TextColumn::make('keluar_pada')->label('Keluar')->dateTime('H:i')->placeholder('Masih di dalam'),
                TextColumn::make('sumber')->label('Sumber')->badge()->color('gray'),
            ])
            ->filters([
                Filter::make('hari_ini')->label('Hari ini')->default()->query(fn (Builder $q) => $q->whereDate('masuk_pada', today())),
                Filter::make('di_dalam')->label('Masih di dalam')->query(fn (Builder $q) => $q->whereNull('keluar_pada')),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat tamu')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('buku_tamu.catat'))
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('nama')->label('Nama')->required()->maxLength(150),
                        TextInput::make('instansi')->label('Asal/instansi')->maxLength(150),
                        TextInput::make('phone')->label('No. WhatsApp')->tel()->placeholder('62812…'),
                        TextInput::make('jumlah_orang')->label('Jumlah orang')->numeric()->minValue(1)->maxValue(100)->default(1),
                        TextInput::make('keperluan')->label('Keperluan')->required()->maxLength(255)->columnSpanFull(),
                        TextInput::make('bertemu')->label('Bertemu')->maxLength(150),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(CatatTamu::class), [...Aksi::polos($data), 'jumlah_orang' => (int) ($data['jumlah_orang'] ?? 1)])),
            ])
            ->recordActions([
                Action::make('keluar')->label('Catat keluar')->icon(Heroicon::OutlinedArrowRightOnRectangle)
                    ->visible(fn (BukuTamu $r): bool => $r->keluar_pada === null && Aksi::bisa('buku_tamu.catat'))
                    ->action(fn (BukuTamu $r) => Aksi::jalankanAtauBeritahu(app(CatatTamuKeluar::class), ['buku_tamu_id' => $r->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBukuTamu::route('/')];
    }
}
