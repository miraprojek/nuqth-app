<?php

namespace App\Filament\Resources\TesRiasec;

use App\Actions\Bk\SimpanTesRiasec;
use App\Filament\Resources\TesRiasec\Pages\ManageTesRiasec;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\TesRiasec;
use App\Support\Pembinaan\Riasec;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Bimbingan karier: tes minat RIASEC (Holland) 30 butir → kode 3 huruf & rekomendasi jurusan/karier. */
class TesRiasecResource extends Resource
{
    protected static ?string $model = TesRiasec::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'BK & Disiplin';

    protected static ?string $navigationLabel = 'Karier (RIASEC)';

    protected static ?string $modelLabel = 'tes minat karier';

    protected static ?string $pluralModelLabel = 'Tes Minat Karier (RIASEC)';

    protected static ?string $slug = 'tes-riasec';

    protected static ?int $navigationSort = 75;

    public static function table(Table $table): Table
    {
        $butir = [];

        foreach (Riasec::BUTIR as $kode => [, $pernyataan]) {
            $butir[] = Radio::make("jawaban.{$kode}")->label($pernyataan)->options([2 => 'Suka', 1 => 'Biasa', 0 => 'Tidak suka'])->inline()->required();
        }

        return $table
            ->emptyStateIcon(Heroicon::OutlinedAcademicCap)
            ->emptyStateHeading('Belum ada tes minat karier')
            ->emptyStateDescription('Isi 30 pernyataan bersama santri untuk mendapatkan kode minat RIASEC.')
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('santri.kelas'))
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (TesRiasec $r): string => $r->santri->kelas->nama ?? ''),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('kode')->label('Kode minat')->fontFamily('mono')->weight('bold')
                    ->description(fn (TesRiasec $r): string => implode(' · ', array_map(fn (string $t): string => Riasec::TIPE[$t] ?? $t, str_split($r->kode)))),
                TextColumn::make('rekomendasi')->label('Rekomendasi jurusan')->wrap()
                    ->state(fn (TesRiasec $r): string => implode(', ', array_slice($r->rekomendasi['jurusan'] ?? [], 0, 4))),
            ])
            ->headerActions([
                Action::make('isi')->label('Isi tes')->icon(Heroicon::OutlinedPlus)->slideOver()
                    ->visible(fn (): bool => Aksi::bisa('bk.karier'))
                    ->schema([
                        Pilihan::santri()->required(),
                        DatePicker::make('tanggal')->label('Tanggal')->default(now())->maxDate(now())->required(),
                        Section::make('Seberapa suka melakukan kegiatan berikut?')->schema($butir),
                        Textarea::make('catatan_konselor')->label('Catatan konselor')->rows(2)->maxLength(2000),
                    ])
                    ->action(function (array $data): void {
                        $data['jawaban'] = array_map('intval', $data['jawaban'] ?? []);
                        Aksi::modal(app(SimpanTesRiasec::class), Aksi::polos($data));
                    }),
            ])
            ->recordActions([
                Action::make('hasil')->label('Hasil')->icon(Heroicon::OutlinedChartBar)->color('gray')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->schema(fn (TesRiasec $r): array => [
                        TextEntry::make('kode')->label('Kode minat')->state($r->kode),
                        TextEntry::make('skor')->label('Skor per tipe (maks. 10)')
                            ->state(collect($r->skor)->map(fn (int $s, string $t): string => (Riasec::TIPE[$t] ?? $t).': '.$s)->values()->all())->listWithLineBreaks(),
                        TextEntry::make('jurusan')->label('Rekomendasi jurusan')->state($r->rekomendasi['jurusan'] ?? [])->badge(),
                        TextEntry::make('karier')->label('Rekomendasi karier')->state($r->rekomendasi['karier'] ?? [])->badge(),
                        TextEntry::make('catatan_konselor')->label('Catatan konselor')->state($r->catatan_konselor)->placeholder('—'),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTesRiasec::route('/')];
    }
}
