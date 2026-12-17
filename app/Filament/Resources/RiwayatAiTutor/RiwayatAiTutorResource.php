<?php

namespace App\Filament\Resources\RiwayatAiTutor;

use App\Actions\Ai\BukaRiwayatTutor;
use App\Agent\ActionRunner;
use App\Filament\Resources\RiwayatAiTutor\Pages\ListRiwayatAiTutor;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\AiTutorSesi;
use App\Support\AksesTutor;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use UnitEnum;

/**
 * Riwayat AI Tutor (Fase 12, D-131 — pengawasan penuh). Baca-saja; daftar dibatasi AksesTutor (wali kelas perwalian,
 * musyrif kamar binaan, pimpinan unit). Isi percakapan hanya dibuka lewat Action BukaRiwayatTutor yang mengaudit.
 */
class RiwayatAiTutorResource extends Resource
{
    protected static ?string $model = AiTutorSesi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Riwayat AI Tutor';

    protected static ?string $modelLabel = 'sesi AI Tutor';

    protected static ?string $pluralModelLabel = 'Riwayat AI Tutor';

    protected static ?string $slug = 'ai-tutor/riwayat';

    protected static ?int $navigationSort = 90;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('ai_tutor.lihat_riwayat') && AksesTutor::santriIds(Aksi::actor()) !== [];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }

        $n = AksesTutor::batasi(AiTutorSesi::query(), Aksi::actor())->where('ditandai', true)
            ->where('created_at', '>=', now()->subDays(7))->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Sesi ditandai di luar koridor (7 hari)';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => AksesTutor::batasi($query->with([
                // Pengawas (mis. musyrif) bisa membina santri di luar cakupan kelasnya: muat tanpa global scope; cakupan dijaga AksesTutor.
                'santri' => fn ($q) => $q->withoutGlobalScopes(), 'santri.kelas' => fn ($q) => $q->withoutGlobalScopes(), 'mapel',
            ])->withCount('pesan'), Aksi::actor()))
            ->defaultSort('terakhir_aktif_pada', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedChatBubbleLeftRight)
            ->emptyStateHeading('Belum ada sesi AI Tutor')
            ->emptyStateDescription('Percakapan santri binaan Anda dengan AI Tutor akan tampil di sini.')
            ->columns([
                TextColumn::make('terakhir_aktif_pada')->label('Terakhir aktif')->dateTime('d/m H:i')->sortable()->placeholder('—'),
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()
                    ->description(fn (AiTutorSesi $s): ?string => $s->santri->kelas?->nama),
                TextColumn::make('judul')->label('Topik')->limit(60)->wrap(),
                TextColumn::make('mapel.nama')->label('Mapel')->placeholder('Umum'),
                TextColumn::make('mode')->label('Mode')->formatStateUsing(fn (string $state): string => ['tanya' => 'Tanya', 'latihan' => 'Latihan', 'hafalan' => 'Hafalan'][$state] ?? $state),
                TextColumn::make('pesan_count')->label('Pesan')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('ditandai')->label('Status')->html()
                    ->formatStateUsing(fn (bool $state): string => Blade::render('<x-nq.status :jenis="$j">{{ $t }}</x-nq.status>',
                        ['j' => $state ? 'warn' : 'ok', 't' => $state ? 'Ditandai' : 'Wajar'])),
            ])
            ->filters([
                TernaryFilter::make('ditandai')->label('Ditandai'),
                SelectFilter::make('mode')->label('Mode')->options(['tanya' => 'Tanya', 'latihan' => 'Latihan', 'hafalan' => 'Hafalan']),
            ])
            ->recordActions([
                Action::make('buka')->label('Baca')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalHeading(fn (AiTutorSesi $s): string => $s->santri->nama.' · '.$s->judul)
                    ->modalDescription('Pembukaan percakapan ini dicatat di log audit.')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->modalContent(function (AiTutorSesi $s) {
                        $hasil = app(ActionRunner::class)->run(app(BukaRiwayatTutor::class), Aksi::actor(), ['sesi_id' => $s->id]);

                        return view('filament.ai-tutor.percakapan', ['sesi' => $s, 'pesan' => $hasil->data['pesan'] ?? []]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRiwayatAiTutor::route('/')];
    }
}
