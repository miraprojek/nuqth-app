<?php

namespace App\Filament\Resources\WaDevice;

use App\Actions\Sistem\PeriksaPerangkatWa;
use App\Actions\Sistem\SimpanPerangkatWa;
use App\Filament\Resources\WaDevice\Pages\ManageWaDevice;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\WaDevice;
use App\Support\Masker;
use BackedEnum;
use Filament\Actions\Action;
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
use Filament\Tables\Table;
use UnitEnum;

/**
 * Perangkat WhatsApp (D-094): jalur broadcast & OTP terpisah, masing-masing dengan cadangan (urutan). API key
 * terenkripsi dan tidak pernah ditampilkan kembali.
 */
class WaDeviceResource extends Resource
{
    protected static ?string $model = WaDevice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Perangkat WhatsApp';

    protected static ?string $modelLabel = 'perangkat WhatsApp';

    protected static ?string $pluralModelLabel = 'Perangkat WhatsApp';

    protected static ?string $slug = 'sistem/perangkat-wa';

    protected static ?int $navigationSort = 31;

    /** @return array<int, Component> */
    private static function isian(bool $baru): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('nama')->label('Nama')->required()->maxLength(100),
            Select::make('peran')->label('Jalur')->options(['broadcast' => 'Broadcast (pengumuman, tagihan…)', 'otp' => 'OTP / 2FA'])->required()->default('broadcast'),
            Select::make('driver')->label('Penyedia')->options(['log' => 'Log (uji, tidak mengirim)', 'gateway' => 'Gateway mandiri (HTTP + API key)', 'fonnte' => 'Fonnte'])
                ->required()->default('log')->live(),
            TextInput::make('url')->label('URL gateway')->url()->visible(fn (Get $get): bool => $get('driver') === 'gateway'),
            TextInput::make('api_key')->label($baru ? 'API key / token' : 'API key baru (kosong = tetap)')->password()->revealable(false)
                ->visible(fn (Get $get): bool => in_array($get('driver'), ['gateway', 'fonnte'], true)),
            TextInput::make('nomor')->label('Nomor pengirim')->tel(),
            TextInput::make('urutan')->label('Urutan (1 = utama)')->numeric()->minValue(1)->maxValue(9)->default(1)->required(),
            TextInput::make('batas_per_menit')->label('Batas pesan/menit')->numeric()->minValue(1)->maxValue(600)->default(20)->required(),
            Toggle::make('aktif')->label('Aktif')->default(true),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('urutan')
            ->emptyStateIcon(Heroicon::OutlinedDevicePhoneMobile)
            ->emptyStateHeading('Belum ada perangkat WhatsApp')
            ->emptyStateDescription('Tanpa perangkat, pesan WA hanya dicatat di log (mode pengembangan).')
            ->columns([
                TextColumn::make('nama')->label('Nama'),
                TextColumn::make('peran')->label('Jalur')->badge()->color('gray')->formatStateUsing(fn (string $state): string => $state === 'otp' ? 'OTP' : 'Broadcast'),
                TextColumn::make('driver')->label('Penyedia')->formatStateUsing(fn (string $state): string => ucfirst($state)),
                TextColumn::make('nomor')->label('Nomor')->formatStateUsing(fn (?string $state): string => $state ? (string) Masker::phone($state) : '—')->fontFamily('mono'),
                TextColumn::make('urutan')->label('Urutan')->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('batas_per_menit')->label('Batas/menit')->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('status_terakhir')->label('Status terakhir')->placeholder('Belum diperiksa')->wrap()
                    ->description(fn (WaDevice $r): ?string => $r->diperiksa_pada?->diffForHumans()),
                IconColumn::make('aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah perangkat')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('notifikasi.kelola'))
                    ->schema(self::isian(true))
                    ->action(fn (array $data) => Aksi::modal(app(SimpanPerangkatWa::class), [...Aksi::polos($data), 'aktif' => (bool) ($data['aktif'] ?? true)])),
            ])
            ->recordActions([
                Action::make('periksa')->label('Periksa')->icon(Heroicon::OutlinedSignal)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('notifikasi.kelola'))
                    ->action(fn (WaDevice $r) => Aksi::jalankanAtauBeritahu(app(PeriksaPerangkatWa::class), ['wa_device_id' => $r->id])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => Aksi::bisa('notifikasi.kelola'))
                    ->fillForm(fn (WaDevice $r): array => $r->only(['nama', 'peran', 'driver', 'url', 'nomor', 'urutan', 'batas_per_menit', 'aktif']))
                    ->schema(self::isian(false))
                    ->action(fn (array $data, WaDevice $r) => Aksi::modal(app(SimpanPerangkatWa::class), [...Aksi::polos($data), 'wa_device_id' => $r->id, 'aktif' => (bool) ($data['aktif'] ?? false)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWaDevice::route('/')];
    }
}
