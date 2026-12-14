<?php

namespace App\Filament\Resources\Konseling;

use App\Actions\Bk\BukaCatatanKonseling;
use App\Actions\Bk\CatatKonseling;
use App\Enums\JenisKonseling;
use App\Enums\StatusKasus;
use App\Filament\Resources\Konseling\Pages\ManageKonseling;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\KasusBk;
use App\Models\Konseling;
use App\Support\Pembinaan\AksesPembinaan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Sesi konseling individu/kelompok (SPEC §6.7). Catatan terenkripsi; hanya peran konselor & mudir yang dapat
 * menulis dan membukanya (R3, agen ditolak). Daftar hanya menampilkan metadata (D-068).
 */
class KonselingResource extends Resource
{
    protected static ?string $model = Konseling::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLockClosed;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'BK & Disiplin';

    protected static ?string $navigationLabel = 'Konseling';

    protected static ?string $modelLabel = 'sesi konseling';

    protected static ?string $pluralModelLabel = 'Konseling';

    protected static ?string $slug = 'konseling';

    protected static ?int $navigationSort = 74;

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedLockClosed)
            ->emptyStateHeading('Belum ada sesi konseling')
            ->emptyStateDescription('Catatan konseling bersifat rahasia dan hanya dapat dibuka konselor & '.mb_strtolower(istilah('mudir')).'.')
            ->defaultSort('waktu', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri' => fn ($q) => $q->withoutGlobalScopes(['unit', 'kelas']), 'kasus', 'konselor']))
            ->columns([
                TextColumn::make('topik')->label('Topik')->searchable()->wrap(),
                TextColumn::make('peserta')->label(istilah('santri'))->state(fn (Konseling $r): string => $r->santri->pluck('nama')->join(', '))->wrap(),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('waktu')->label('Waktu')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('kasus.judul')->label('Kasus')->placeholder('—')->limit(30),
                TextColumn::make('konselor.name')->label('Konselor')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(JenisKonseling::class),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat sesi')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => AksesPembinaan::bukaKonseling(Aksi::actor()))
                    ->modalDescription('Catatan dienkripsi dan hanya dapat dibuka konselor & '.mb_strtolower(istilah('mudir')).'.')
                    ->schema([
                        Radio::make('jenis')->label('Jenis')->options(JenisKonseling::class)->default(JenisKonseling::Individu->value)->inline()->required(),
                        Pilihan::santri('santri_ids', true)->required(),
                        Select::make('kasus_bk_id')->label('Terkait kasus (opsional)')
                            ->options(fn (): array => KasusBk::query()->where('status', '!=', StatusKasus::Selesai->value)->latest('tanggal_buka')->limit(100)->pluck('judul', 'id')->all())->searchable(),
                        DateTimePicker::make('waktu')->label('Waktu sesi')->seconds(false)->default(now())->maxDate(now())->required(),
                        TextInput::make('topik')->label('Topik (tampil di daftar)')->required()->maxLength(200)->helperText('Jangan tulis detail rahasia di topik.'),
                        Textarea::make('catatan_rahasia')->label('Catatan konseling')->rows(5)->required()->minLength(5)->maxLength(10000),
                        Textarea::make('tindak_lanjut_rahasia')->label('Rencana tindak lanjut')->rows(3)->maxLength(5000),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(CatatKonseling::class), Aksi::polos([...$data, 'santri_ids' => array_map('intval', $data['santri_ids'] ?? [])]))),
            ])
            ->recordActions([
                Action::make('buka')->label('Buka catatan')->icon(Heroicon::OutlinedEye)
                    ->visible(fn (): bool => AksesPembinaan::bukaKonseling(Aksi::actor()))
                    ->requiresConfirmation()->modalHeading('Buka catatan rahasia?')->modalDescription('Pembukaan catatan dicatat di log audit.')
                    ->action(function (Konseling $r, ManageKonseling $livewire): void {
                        $hasil = Aksi::modal(app(BukaCatatanKonseling::class), ['id' => $r->id], 'Catatan dibuka');
                        $livewire->catatanTerbuka = ['id' => $r->id, 'topik' => $r->topik, 'catatan' => (string) $hasil->data['catatan'], 'tindak_lanjut' => $hasil->data['tindak_lanjut'] ?? null];
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageKonseling::route('/')];
    }
}
