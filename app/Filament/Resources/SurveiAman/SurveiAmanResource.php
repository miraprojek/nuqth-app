<?php

namespace App\Filament\Resources\SurveiAman;

use App\Actions\Santri\Bsan\BukaSurveiRasaAman;
use App\Actions\Santri\Bsan\TutupSurveiRasaAman;
use App\Filament\Resources\SurveiAman\Pages\ManageSurveiAman;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\SurveiAman;
use App\Models\SurveiAmanJawaban;
use App\Support\Pembinaan\SurveiRasaAman;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Survei rasa aman anonim (BSAN): skor 0–100, persentase santri yang merasa tidak aman, rata per butir. */
class SurveiAmanResource extends Resource
{
    protected static ?string $model = SurveiAman::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFaceSmile;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Aman & Nyaman';

    protected static ?string $navigationLabel = 'Survei Rasa Aman';

    protected static ?string $modelLabel = 'survei rasa aman';

    protected static ?string $pluralModelLabel = 'Survei Rasa Aman';

    protected static ?string $slug = 'survei-aman';

    protected static ?int $navigationSort = 96;

    public static function table(Table $table): Table
    {
        $lampu = ['ok' => ['success', Heroicon::OutlinedCheckCircle], 'warn' => ['warning', Heroicon::OutlinedExclamationCircle], 'danger' => ['danger', Heroicon::OutlinedExclamationTriangle]];

        return $table
            ->emptyStateIcon(Heroicon::OutlinedFaceSmile)
            ->emptyStateHeading('Belum ada survei')
            ->emptyStateDescription('Buka survei rasa aman anonim, lalu bagikan tautan & kodenya kepada '.mb_strtolower(istilah('santri')).'.')
            ->defaultSort('mulai', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('jawaban')->withAvg('jawaban', 'skor')
                ->withCount(['jawaban as tidak_aman_count' => fn (Builder $q) => $q->where('merasa_tidak_aman', true)]))
            ->columns([
                TextColumn::make('judul')->label('Survei')->searchable()->description(fn (SurveiAman $r): string => $r->mulai->format('d/m/Y').' – '.$r->selesai->format('d/m/Y')),
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->copyable(),
                TextColumn::make('jawaban_count')->label('Responden')->alignEnd(),
                TextColumn::make('jawaban_avg_skor')->label('Skor rasa aman')->alignEnd()->placeholder('—')
                    ->formatStateUsing(fn ($state): string => number_format((float) $state, 1, ',', '.'))
                    ->badge()
                    ->color(fn ($state): string => $lampu[SurveiRasaAman::lampu((float) $state)][0] ?? 'gray')
                    ->icon(fn ($state): ?Heroicon => $lampu[SurveiRasaAman::lampu((float) $state)][1] ?? null),
                TextColumn::make('tidak_aman_count')->label('Merasa tidak aman')->alignEnd()
                    ->formatStateUsing(function (SurveiAman $r): string {
                        $n = (int) $r->getAttribute('jawaban_count');

                        return $n > 0 ? round((int) $r->getAttribute('tidak_aman_count') * 100 / $n).'%' : '—';
                    }),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (SurveiAman $r): string => $r->terbuka() ? 'Dibuka' : 'Ditutup')
                    ->color(fn (SurveiAman $r): string => $r->terbuka() ? 'success' : 'gray')
                    ->icon(fn (SurveiAman $r): Heroicon => $r->terbuka() ? Heroicon::OutlinedLockOpen : Heroicon::OutlinedLockClosed),
            ])
            ->headerActions([
                Action::make('buka')->label('Buka survei')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('bsan.kelola'))
                    ->schema([
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit'),
                        TextInput::make('judul')->label('Judul')->default('Survei Rasa Aman '.now()->translatedFormat('F Y'))->required()->maxLength(150),
                        DatePicker::make('mulai')->label('Mulai')->default(now())->required(),
                        DatePicker::make('selesai')->label('Selesai')->default(now()->addDays(14))->required()->afterOrEqual('mulai'),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(BukaSurveiRasaAman::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('tautan')->label('Tautan')->icon(Heroicon::OutlinedLink)->color('gray')
                    ->url(fn (SurveiAman $r): string => route('bsan.survei', ['kode' => $r->kode]), shouldOpenInNewTab: true),
                Action::make('hasil')->label('Hasil per butir')->icon(Heroicon::OutlinedChartBar)->color('gray')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->schema(function (SurveiAman $r): array {
                        $jawaban = SurveiAmanJawaban::query()->where('survei_aman_id', $r->id)->pluck('jawaban');
                        $baris = [];

                        foreach (SurveiRasaAman::BUTIR as $k => $pernyataan) {
                            $nilai = $jawaban->map(fn (array $j): int => (int) ($j[$k] ?? 0))->filter();
                            $baris[] = TextEntry::make("butir_{$k}")->label($pernyataan)
                                ->state($nilai->isEmpty() ? '—' : number_format((float) $nilai->avg(), 2, ',', '.').' / 4 · '.$nilai->filter(fn (int $n): bool => $n <= 2)->count().' tidak setuju');
                        }

                        return $baris;
                    }),
                Action::make('tutup')->label('Tutup')->icon(Heroicon::OutlinedLockClosed)->color('danger')
                    ->visible(fn (SurveiAman $r): bool => $r->status === 'dibuka' && Aksi::bisa('bsan.kelola'))
                    ->requiresConfirmation()
                    ->action(fn (SurveiAman $r) => Aksi::modal(app(TutupSurveiRasaAman::class), ['id' => $r->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSurveiAman::route('/')];
    }
}
