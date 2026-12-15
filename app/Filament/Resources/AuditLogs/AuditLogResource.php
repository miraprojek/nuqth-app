<?php

namespace App\Filament\Resources\AuditLogs;

use App\Agent\Channel;
use App\Agent\Risk;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Filament\Support\GrupNavigasi;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Riwayat Aktivitas (SPEC §6.15, §14): hanya-baca, tidak bisa diubah/dihapus dari UI.
 */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Riwayat Aktivitas';

    protected static ?string $modelLabel = 'aktivitas';

    protected static ?string $pluralModelLabel = 'Riwayat Aktivitas';

    protected static ?string $slug = 'riwayat-aktivitas';

    protected static ?int $navigationSort = 90;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s')
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Pengguna')
                    ->placeholder('Sistem')
                    ->searchable(),
                TextColumn::make('channel')
                    ->label('Kanal')
                    ->badge()
                    ->formatStateUsing(fn (Channel $state): string => $state->label())
                    ->color(fn (Channel $state): string => $state === Channel::Mcp ? 'warning' : 'gray'),
                TextColumn::make('action')
                    ->label('Tindakan')
                    ->searchable(),
                TextColumn::make('risk')
                    ->label('Risiko')
                    ->badge()
                    ->formatStateUsing(fn (Risk $state): string => $state->value)
                    ->color(fn (Risk $state): string => match ($state) {
                        Risk::R0 => 'gray',
                        Risk::R1 => 'info',
                        Risk::R2 => 'warning',
                        Risk::R3 => 'danger',
                    }),
                TextColumn::make('subject_type')
                    ->label('Subjek')
                    ->formatStateUsing(fn (AuditLog $record): string => class_basename((string) $record->subject_type).' #'.$record->subject_id)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('channel')
                    ->label('Kanal')
                    ->options(collect(Channel::cases())->mapWithKeys(fn (Channel $c): array => [$c->value => $c->label()])->all()),
                SelectFilter::make('risk')
                    ->label('Risiko')
                    ->options(collect(Risk::cases())->mapWithKeys(fn (Risk $r): array => [$r->value => $r->label()])->all()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ringkasan')
                ->columns(3)
                ->schema([
                    TextEntry::make('created_at')->label('Waktu')->dateTime('d M Y H:i:s'),
                    TextEntry::make('user.name')->label('Pengguna')->placeholder('Sistem'),
                    TextEntry::make('channel')->label('Kanal')->formatStateUsing(fn (Channel $state): string => $state->label()),
                    TextEntry::make('action')->label('Tindakan'),
                    TextEntry::make('risk')->label('Risiko')->formatStateUsing(fn (Risk $state): string => $state->label()),
                    TextEntry::make('agent_token_id')->label('Token agent')->placeholder('—'),
                    TextEntry::make('ip')->label('Alamat IP')->placeholder('—'),
                ]),
            Section::make('Perubahan')
                ->columns(2)
                ->schema([
                    self::jsonEntry('before', 'Sebelum'),
                    self::jsonEntry('after', 'Sesudah'),
                    self::jsonEntry('meta', 'Metadata (input dimasking)')->columnSpanFull(),
                ]),
        ]);
    }

    private static function jsonEntry(string $attribute, string $label): TextEntry
    {
        return TextEntry::make($attribute)
            ->label($label)
            ->state(fn (AuditLog $record): ?string => $record->{$attribute} === null
                ? null
                : (string) json_encode($record->{$attribute}, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            ->placeholder('—')
            ->fontFamily(FontFamily::Mono)
            ->extraAttributes(['class' => 'whitespace-pre-wrap']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
            'view' => ViewAuditLog::route('/{record}'),
        ];
    }
}
