<?php

namespace App\Filament\Resources\WebhookKiriman;

use App\Actions\Sistem\Integrasi\KirimUlangWebhook;
use App\Filament\Resources\WebhookKiriman\Pages\ManageWebhookKiriman;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\WebhookKiriman;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Riwayat kiriman webhook: status, kode respons, percobaan, kirim ulang. */
class WebhookKirimanResource extends Resource
{
    protected static ?string $model = WebhookKiriman::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Log Webhook';

    protected static ?string $modelLabel = 'kiriman webhook';

    protected static ?string $pluralModelLabel = 'Log Webhook';

    protected static ?string $slug = 'sistem/log-webhook';

    protected static ?int $navigationSort = 42;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('api.view');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('langganan'))
            ->defaultSort('id', 'desc')
            ->poll('30s')
            ->emptyStateIcon(Heroicon::OutlinedQueueList)
            ->emptyStateHeading('Belum ada kiriman webhook')
            ->columns([
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d/m H:i')->sortable(),
                TextColumn::make('event')->label('Event')->badge()->color('gray'),
                TextColumn::make('langganan.nama')->label('Webhook'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        WebhookKiriman::TERKIRIM => 'success', WebhookKiriman::GAGAL => 'danger', default => 'warning',
                    })
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        WebhookKiriman::TERKIRIM => Heroicon::OutlinedCheckCircle, WebhookKiriman::GAGAL => Heroicon::OutlinedXCircle, default => Heroicon::OutlinedClock,
                    })
                    ->description(fn (WebhookKiriman $k): ?string => $k->galat),
                TextColumn::make('kode_respons')->label('HTTP')->placeholder('—')->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('percobaan')->label('Coba')->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('jadwal_kirim')->label('Jadwal berikut')->dateTime('d/m H:i')
                    ->visible(true)->placeholder('—')
                    ->formatStateUsing(fn (WebhookKiriman $k, mixed $state): string => $k->status === WebhookKiriman::MENUNGGU ? $k->jadwal_kirim->format('d/m H:i') : '—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options([WebhookKiriman::MENUNGGU => 'Menunggu', WebhookKiriman::TERKIRIM => 'Terkirim', WebhookKiriman::GAGAL => 'Gagal']),
                SelectFilter::make('event')->label('Event')->options(fn (): array => array_combine(array_keys((array) config('nuqth_webhook.event', [])), array_keys((array) config('nuqth_webhook.event', [])))),
            ])
            ->recordActions([
                Action::make('ulang')->label('Kirim ulang')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                    ->visible(fn (WebhookKiriman $k): bool => $k->status === WebhookKiriman::GAGAL && Aksi::bisa('api.kelola'))
                    ->requiresConfirmation()
                    ->action(fn (WebhookKiriman $k) => Aksi::jalankanAtauBeritahu(app(KirimUlangWebhook::class), ['webhook_kiriman_id' => $k->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWebhookKiriman::route('/')];
    }
}
