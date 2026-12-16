<?php

namespace App\Filament\Resources\NotifikasiOutbox;

use App\Actions\Sistem\KirimUlangNotifikasi;
use App\Enums\KanalNotifikasi;
use App\Enums\StatusOutbox;
use App\Filament\Resources\NotifikasiOutbox\Pages\ManageNotifikasiOutbox;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\NotifikasiOutbox;
use App\Support\Masker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Log antrean notifikasi (outbox): status kirim, percobaan, alasan gagal, dan kirim ulang. Nomor tujuan disamarkan. */
class NotifikasiOutboxResource extends Resource
{
    protected static ?string $model = NotifikasiOutbox::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Log Notifikasi';

    protected static ?string $modelLabel = 'pesan';

    protected static ?string $pluralModelLabel = 'Log Notifikasi';

    protected static ?string $slug = 'sistem/log-notifikasi';

    protected static ?int $navigationSort = 32;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('30s')
            ->emptyStateIcon(Heroicon::OutlinedInboxStack)
            ->emptyStateHeading('Belum ada pesan')
            ->columns([
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d/m H:i')->sortable(),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray'),
                TextColumn::make('kanal')->label('Kanal')->badge(),
                TextColumn::make('tujuan')->label('Tujuan')->fontFamily('mono')
                    ->formatStateUsing(fn (string $state, NotifikasiOutbox $r): string => match (true) {
                        $r->kanal === KanalNotifikasi::WhatsApp, $r->kanal === KanalNotifikasi::Api && str_starts_with($state, '+') => (string) Masker::phone($state),
                        $r->kanal === KanalNotifikasi::Email, $r->kanal === KanalNotifikasi::Api => (string) preg_replace('/(?<=.).(?=[^@]*@)/', '•', $state),
                        default => $state,
                    })
                    ->description(fn (NotifikasiOutbox $r): ?string => $r->penerima_nama),
                TextColumn::make('isi')->label('Isi')->limit(60)->tooltip(fn (NotifikasiOutbox $r): string => $r->isi)->wrap(),
                TextColumn::make('prioritas')->label('Prioritas')->badge(),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (NotifikasiOutbox $r): ?string => $r->error ?? ($r->ditunda_jam_tenang && $r->status === StatusOutbox::Menunggu ? 'Ditahan jam tenang s.d. '.$r->jadwal_kirim->format('H:i') : null)),
                TextColumn::make('percobaan')->label('Coba')->extraAttributes(['class' => 'nq-angka']),
                IconColumn::make('mode_uji')->label('Uji')->boolean()->trueIcon(Heroicon::OutlinedBeaker)->falseIcon(null),
                TextColumn::make('terkirim_pada')->label('Terkirim')->dateTime('d/m H:i')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusOutbox::class),
                SelectFilter::make('kanal')->label('Kanal')->options(KanalNotifikasi::class),
                TernaryFilter::make('mode_uji')->label('Mode uji'),
            ])
            ->recordActions([
                Action::make('ulang')->label('Kirim ulang')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                    ->visible(fn (NotifikasiOutbox $r): bool => $r->status === StatusOutbox::Gagal && Aksi::bisa('notifikasi.kelola'))
                    ->requiresConfirmation()
                    ->action(fn (NotifikasiOutbox $r) => Aksi::jalankanAtauBeritahu(app(KirimUlangNotifikasi::class), ['notifikasi_outbox_id' => $r->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageNotifikasiOutbox::route('/')];
    }
}
