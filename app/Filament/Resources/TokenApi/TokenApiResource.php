<?php

namespace App\Filament\Resources\TokenApi;

use App\Actions\Sistem\Integrasi\CabutTokenApi;
use App\Actions\Sistem\Integrasi\PerpanjangTokenApi;
use App\Api\Skop;
use App\Filament\Resources\TokenApi\Pages\ManageTokenApi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\TokenApi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Token REST API v1 (D-120): pemilik, skop, masa berlaku, IP; nilai token hanya tampil sekali saat dibuat. */
class TokenApiResource extends Resource
{
    protected static ?string $model = TokenApi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Token API';

    protected static ?string $modelLabel = 'token API';

    protected static ?string $pluralModelLabel = 'Token API';

    protected static ?string $slug = 'sistem/token-api';

    protected static ?int $navigationSort = 40;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('api.view');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pemilik', 'pembuat']))
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedKey)
            ->emptyStateHeading('Belum ada token API')
            ->emptyStateDescription('Buat token untuk integrasi (n8n, aplikasi lain). Token mewarisi izin pemiliknya dan dibatasi skop.')
            ->columns([
                TextColumn::make('name')->label('Nama')->weight('semibold')->description(fn (TokenApi $t): ?string => $t->catatan)->searchable(),
                TextColumn::make('pemilik.name')->label('Pemilik')->description(fn (TokenApi $t): ?string => $t->pembuat !== null ? 'Dibuat oleh '.$t->pembuat->name : null),
                TextColumn::make('abilities')->label('Skop')->badge()->color('gray')
                    ->getStateUsing(fn (TokenApi $t): array => $t->skop())
                    ->tooltip(fn (TokenApi $t): string => implode(', ', array_map(fn (string $s): string => Skop::label($s), $t->skop())))
                    ->limitList(3)->expandableLimitedList(),
                TextColumn::make('ip_diizinkan')->label('IP diizinkan')->getStateUsing(fn (TokenApi $t): string => $t->ip_diizinkan === null || $t->ip_diizinkan === [] ? 'Semua' : implode(', ', $t->ip_diizinkan))
                    ->fontFamily('mono')->size('xs'),
                TextColumn::make('expires_at')->label('Berlaku s.d.')->dateTime('d/m/Y')->sortable()
                    ->badge()->color(fn (TokenApi $t): string => $t->kedaluwarsa() ? 'danger' : ($t->expires_at !== null && $t->expires_at->diffInDays(now(), true) < 7 ? 'warning' : 'gray'))
                    ->icon(fn (TokenApi $t): ?Heroicon => $t->kedaluwarsa() ? Heroicon::OutlinedXCircle : null)
                    ->description(fn (TokenApi $t): ?string => $t->kedaluwarsa() ? 'Kedaluwarsa' : null),
                TextColumn::make('last_used_at')->label('Terakhir dipakai')->since()->placeholder('Belum pernah')->sortable(),
            ])
            ->filters([
                TernaryFilter::make('aktif')->label('Masih berlaku')
                    ->queries(
                        true: fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                        false: fn (Builder $q) => $q->where('expires_at', '<=', now()),
                    ),
            ])
            ->recordActions([
                Action::make('perpanjang')->label('Perpanjang')->icon(Heroicon::OutlinedCalendarDays)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('api.kelola'))
                    ->schema([TextInput::make('berlaku_hari')->label('Berlaku (hari dari hari ini)')->numeric()->minValue(1)->maxValue((int) config('nuqth.api.token_maks_hari', 90))->default(30)->required()])
                    ->action(fn (TokenApi $t, array $data) => Aksi::jalankanAtauBeritahu(app(PerpanjangTokenApi::class), ['token_id' => $t->id, 'berlaku_hari' => (int) $data['berlaku_hari']])),
                Action::make('cabut')->label('Cabut')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (): bool => Aksi::bisa('api.kelola'))
                    ->requiresConfirmation()
                    ->modalDescription('Token langsung tidak berlaku. Integrasi yang memakainya akan menerima 401.')
                    ->action(fn (TokenApi $t) => Aksi::jalankanAtauBeritahu(app(CabutTokenApi::class), ['token_id' => $t->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTokenApi::route('/')];
    }
}
