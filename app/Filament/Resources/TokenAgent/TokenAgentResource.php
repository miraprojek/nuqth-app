<?php

namespace App\Filament\Resources\TokenAgent;

use App\Actions\Agent\BuatTokenAgent;
use App\Actions\Agent\CabutTokenAgent;
use App\Actions\Agent\PerpanjangTokenAgent;
use App\Api\Skop;
use App\Filament\Resources\TokenAgent\Pages\ManageTokenAgent;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\AgentAksi;
use App\Models\AgentToken;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use UnitEnum;

/**
 * Token AI agent MCP (Fase 12, D-125): penanggung jawab, skop, risiko maks R0/R1, kuota harian, IP, masa berlaku ≤ 90 hari.
 * Nilai token hanya tampil sekali saat dibuat. Semua tindakan R3 (manusia saja) lewat Action agent.*.
 */
class TokenAgentResource extends Resource
{
    protected static ?string $model = AgentToken::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Token AI Agent';

    protected static ?string $modelLabel = 'token AI agent';

    protected static ?string $pluralModelLabel = 'Token AI Agent';

    protected static ?string $slug = 'agent/token';

    protected static ?int $navigationSort = 11;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('agent.view');
    }

    public static function risiko(mixed $risiko, bool $ringkas = false): string
    {
        return Blade::render('<x-nq.risiko :risiko="$r" :ringkas="$k" />', ['r' => $risiko, 'k' => $ringkas]);
    }

    public static function status(AgentToken $t): string
    {
        $jenis = $t->aktif() ? 'ok' : ($t->dicabut() ? 'danger' : 'warn');

        return Blade::render('<x-nq.status :jenis="$j">{{ $l }}</x-nq.status>', ['j' => $jenis, 'l' => $t->statusLabel()]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('penanggungJawab')
                ->withCount([
                    'logSesi as panggilan_hari_ini' => fn (Builder $l) => $l->where('created_at', '>=', today()),
                    'logSesi as panggilan_7_hari' => fn (Builder $l) => $l->where('created_at', '>=', today()->subDays(6)),
                    'aksi as aksi_menunggu' => fn (Builder $a) => $a->where('status', AgentAksi::MENUNGGU)->where('kedaluwarsa_pada', '>', now()),
                ]))
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedCpuChip)
            ->emptyStateHeading('Belum ada token AI agent')
            ->emptyStateDescription('Buat token untuk menyambungkan Claude Code, Hermes, atau agent MCP lain. Agent hanya bisa membaca dan menulis ringan; tindakan berisiko masuk Antrean Persetujuan.')
            ->columns([
                TextColumn::make('nama')->label('Agent')->weight('semibold')->searchable()
                    ->description(fn (AgentToken $t): string => $t->awalan.'…'),
                TextColumn::make('status')->label('Status')->html()->getStateUsing(fn (AgentToken $t): string => self::status($t)),
                TextColumn::make('penanggungJawab.name')->label('Penanggung jawab'),
                TextColumn::make('skop')->label('Skop')->badge()->color('gray')
                    ->getStateUsing(fn (AgentToken $t): array => $t->skop)
                    ->tooltip(fn (AgentToken $t): string => implode(', ', array_map(fn (string $s): string => Skop::label($s), $t->skop)))
                    ->limitList(3)->expandableLimitedList(),
                TextColumn::make('risiko_maks')->label('Langsung s.d.')->html()->formatStateUsing(fn (mixed $state): string => self::risiko($state)),
                TextColumn::make('panggilan_hari_ini')->label('Hari ini')->alignEnd()->extraAttributes(['class' => 'nq-angka'])
                    ->formatStateUsing(fn (int $state, AgentToken $t): string => number_format($state, 0, ',', '.').' / '.number_format($t->kuota_panggilan_harian, 0, ',', '.')),
                TextColumn::make('panggilan_7_hari')->label('7 hari')->numeric(thousandsSeparator: '.')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('aksi_menunggu')->label('Menunggu')->alignEnd()->badge()->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
                TextColumn::make('kedaluwarsa_pada')->label('Berlaku s.d.')->dateTime('d/m/Y')->sortable(),
                TextColumn::make('terakhir_dipakai_pada')->label('Terakhir aktif')->since()->placeholder('Belum pernah'),
            ])
            ->filters([
                SelectFilter::make('keadaan')->label('Status')
                    ->options(['aktif' => 'Aktif', 'kedaluwarsa' => 'Kedaluwarsa', 'dicabut' => 'Dicabut'])
                    ->query(fn (Builder $q, array $data): Builder => match ($data['value'] ?? null) {
                        'aktif' => $q->whereNull('dicabut_pada')->where('kedaluwarsa_pada', '>', now()),
                        'kedaluwarsa' => $q->whereNull('dicabut_pada')->where('kedaluwarsa_pada', '<=', now()),
                        'dicabut' => $q->whereNotNull('dicabut_pada'),
                        default => $q,
                    }),
            ])
            ->recordActions([
                Action::make('perpanjang')->label('Perpanjang')->icon(Heroicon::OutlinedCalendarDays)->color('gray')
                    ->visible(fn (AgentToken $t): bool => Aksi::bisa('agent.kelola') && ! $t->dicabut())
                    ->schema([TextInput::make('masa_hari')->label('Berlaku (hari dari hari ini)')->numeric()->minValue(1)->maxValue(BuatTokenAgent::MAKS_HARI)->default(30)->required()])
                    ->action(fn (AgentToken $t, array $data) => Aksi::jalankanAtauBeritahu(app(PerpanjangTokenAgent::class), ['agent_token_id' => $t->id, 'masa_hari' => (int) $data['masa_hari']])),
                Action::make('cabut')->label('Cabut')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (AgentToken $t): bool => Aksi::bisa('agent.kelola') && ! $t->dicabut())
                    ->requiresConfirmation()
                    ->modalHeading('Cabut token agent')
                    ->modalDescription('Agent langsung ditolak (401) dan pengajuan R2-nya yang masih menunggu ikut dibatalkan.')
                    ->action(fn (AgentToken $t) => Aksi::jalankanAtauBeritahu(app(CabutTokenAgent::class), ['agent_token_id' => $t->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTokenAgent::route('/')];
    }
}
