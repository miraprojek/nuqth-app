<?php

namespace App\Filament\Resources\LogSesiAgent;

use App\Filament\Resources\LogSesiAgent\Pages\ListLogSesiAgent;
use App\Filament\Resources\TokenAgent\TokenAgentResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\AgentLogSesi;
use App\Models\AgentToken;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Blade;
use UnitEnum;

/** Log sesi AI agent (baca-saja): setiap panggilan tool MCP, input dimasking, durasi, status, tautan audit/pengajuan. */
class LogSesiAgentResource extends Resource
{
    protected static ?string $model = AgentLogSesi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Log Sesi Agent';

    protected static ?string $modelLabel = 'log sesi agent';

    protected static ?string $pluralModelLabel = 'Log Sesi Agent';

    protected static ?string $slug = 'agent/log-sesi';

    protected static ?int $navigationSort = 12;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('agent.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $status = ['ok' => ['ok', 'Berhasil'], 'pending_approval' => ['warn', 'Menunggu persetujuan'], 'rejected' => ['danger', 'Ditolak'], 'error' => ['danger', 'Galat']];

        return $table
            ->modifyQueryUsing(fn ($q) => $q->with('token'))
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedQueueList)
            ->emptyStateHeading('Belum ada aktivitas agent')
            ->emptyStateDescription('Setiap panggilan tool MCP tercatat di sini, termasuk yang ditolak.')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d/m H:i:s')->sortable(),
                TextColumn::make('token.nama')->label('Agent'),
                TextColumn::make('tool')->label('Tool')->fontFamily('mono')->size('xs')->searchable(),
                TextColumn::make('risiko')->label('Risiko')->html()->formatStateUsing(fn (string $state): string => TokenAgentResource::risiko($state, true)),
                TextColumn::make('status')->label('Hasil')->html()
                    ->formatStateUsing(fn (string $state, AgentLogSesi $l): string => Blade::render('<x-nq.status :jenis="$j">{{ $t }}</x-nq.status>',
                        ['j' => $status[$state][0] ?? 'netral', 't' => ($status[$state][1] ?? $state).($l->kode_galat ? ' · '.$l->kode_galat : '')])),
                TextColumn::make('durasi_ms')->label('Durasi')->alignEnd()->extraAttributes(['class' => 'nq-angka'])
                    ->formatStateUsing(fn (int $state): string => number_format($state, 0, ',', '.').' ms'),
            ])
            ->filters([
                SelectFilter::make('agent_token_id')->label('Agent')->options(fn (): array => AgentToken::query()->orderBy('nama')->pluck('nama', 'id')->all()),
                SelectFilter::make('status')->label('Hasil')->options(array_map(fn (array $s): string => $s[1], $status)),
                SelectFilter::make('risiko')->label('Risiko')->options(['R0' => 'R0 · Baca', 'R1' => 'R1 · Tulis ringan', 'R2' => 'R2 · Butuh persetujuan']),
                SelectFilter::make('tool')->label('Tool')->searchable()
                    ->options(fn (): array => AgentLogSesi::query()->distinct()->orderBy('tool')->pluck('tool', 'tool')->all()),
            ])
            ->recordActions([
                Action::make('rinci')->label('Rinci')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalHeading(fn (AgentLogSesi $l): string => $l->tool.' · '.$l->created_at->format('d/m/Y H:i:s'))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (AgentLogSesi $l) => view('filament.agent.log-rinci', ['log' => $l])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLogSesiAgent::route('/')];
    }
}
