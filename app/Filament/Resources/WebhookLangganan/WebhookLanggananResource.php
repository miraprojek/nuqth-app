<?php

namespace App\Filament\Resources\WebhookLangganan;

use App\Actions\Sistem\Integrasi\HapusWebhook;
use App\Actions\Sistem\Integrasi\PutarRahasiaWebhook;
use App\Actions\Sistem\Integrasi\SimpanWebhook;
use App\Actions\Sistem\Integrasi\UjiWebhook;
use App\Filament\Resources\WebhookLangganan\Pages\ManageWebhookLangganan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\WebhookLangganan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Webhook keluar ber-HMAC (D-123): langganan per event, uji kirim, ganti rahasia. */
class WebhookLanggananResource extends Resource
{
    protected static ?string $model = WebhookLangganan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Webhook Keluar';

    protected static ?string $modelLabel = 'webhook';

    protected static ?string $pluralModelLabel = 'Webhook Keluar';

    protected static ?string $slug = 'sistem/webhook';

    protected static ?int $navigationSort = 41;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('api.view');
    }

    /** @return array<string, string> */
    public static function pilihanEvent(): array
    {
        return collect((array) config('nuqth_webhook.event', []))->mapWithKeys(fn (array $e, string $k): array => [$k => "{$k} — {$e['label']}"])->all();
    }

    /** @return list<Component|Field> */
    public static function isian(): array
    {
        return [
            TextInput::make('nama')->label('Nama')->placeholder('mis. n8n — tiket baru')->required()->maxLength(120),
            TextInput::make('url')->label('URL penerima')->placeholder('https://n8n.contoh.id/webhook/…')->url()->required()->maxLength(500)
                ->helperText('Wajib https dan dapat diakses publik. Alamat jaringan internal ditolak.'),
            CheckboxList::make('event')->label('Event')->options(fn (): array => self::pilihanEvent())->required()->columns(1)->bulkToggleable(),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedPaperAirplane)
            ->emptyStateHeading('Belum ada webhook')
            ->emptyStateDescription('Kirim peristiwa (tiket baru, tagihan lunas, SPMB diterima, …) ke n8n atau sistem lain secara otomatis.')
            ->columns([
                TextColumn::make('nama')->label('Nama')->weight('semibold')->description(fn (WebhookLangganan $w): string => $w->url)->searchable(),
                TextColumn::make('event')->label('Event')->badge()->color('gray')->limitList(3)->expandableLimitedList(),
                TextColumn::make('is_aktif')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->icon(fn (bool $state): Heroicon => $state ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedPauseCircle)
                    ->description(fn (WebhookLangganan $w): ?string => $w->gagal_beruntun > 0 ? "{$w->gagal_beruntun} gagal beruntun" : null),
                TextColumn::make('rahasia')->label('Rahasia')->getStateUsing(fn (WebhookLangganan $w): string => $w->rahasiaTersamar())->fontFamily('mono')->size('xs'),
                TextColumn::make('terakhir_kirim_pada')->label('Terakhir terkirim')->since()->placeholder('Belum pernah'),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('api.kelola'))
                    ->fillForm(fn (WebhookLangganan $w): array => $w->only(['nama', 'url', 'event', 'is_aktif']))
                    ->schema([...self::isian(), Toggle::make('is_aktif')->label('Aktif')])
                    ->action(fn (WebhookLangganan $w, array $data) => Aksi::jalankanAtauBeritahu(app(SimpanWebhook::class), ['webhook_langganan_id' => $w->id, ...$data])),
                Action::make('uji')->label('Kirim uji')->icon(Heroicon::OutlinedBeaker)->color('gray')
                    ->visible(fn (WebhookLangganan $w): bool => $w->is_aktif && Aksi::bisa('api.kelola'))
                    ->action(fn (WebhookLangganan $w) => Aksi::jalankanAtauBeritahu(app(UjiWebhook::class), ['webhook_langganan_id' => $w->id])),
                Action::make('putar')->label('Ganti rahasia')->icon(Heroicon::OutlinedKey)->color('warning')
                    ->visible(fn (): bool => Aksi::bisa('api.kelola'))
                    ->requiresConfirmation()->modalDescription('Rahasia lama langsung tidak berlaku. Perbarui penerima setelah ini.')
                    ->action(function (WebhookLangganan $w, ManageWebhookLangganan $livewire): void {
                        $hasil = Aksi::jalankanAtauBeritahu(app(PutarRahasiaWebhook::class), ['webhook_langganan_id' => $w->id]);
                        if ($hasil !== null && is_array($hasil->data) && is_string($hasil->data['rahasia'] ?? null)) {
                            $livewire->tampilkanRahasia($hasil->data['rahasia']);
                        }
                    }),
                Action::make('hapus')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn (): bool => Aksi::bisa('api.kelola'))
                    ->requiresConfirmation()
                    ->action(fn (WebhookLangganan $w) => Aksi::jalankanAtauBeritahu(app(HapusWebhook::class), ['webhook_langganan_id' => $w->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWebhookLangganan::route('/')];
    }
}
