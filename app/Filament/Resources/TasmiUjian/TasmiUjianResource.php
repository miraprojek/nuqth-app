<?php

namespace App\Filament\Resources\TasmiUjian;

use App\Actions\Tahfidz\CatatUjianTasmi;
use App\Filament\Resources\TasmiUjian\Pages\ManageTasmiUjian;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\TasmiUjian;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Ujian tasmi' per juz: kelancaran, tajwid, fashahah → nilai akhir & predikat (SPEC §6.7). */
class TasmiUjianResource extends Resource
{
    protected static ?string $model = TasmiUjian::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMicrophone;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Tahfidz';

    protected static ?string $navigationLabel = "Ujian Tasmi'";

    protected static ?string $modelLabel = "ujian tasmi'";

    protected static ?string $pluralModelLabel = "Ujian Tasmi'";

    protected static ?string $slug = 'ujian-tasmi';

    protected static ?int $navigationSort = 54;

    public static function table(Table $table): Table
    {
        $nilai = fn (string $nama, string $label) => TextInput::make($nama)->label($label)->numeric()->minValue(0)->maxValue(100)->required()->extraInputAttributes(['class' => 'nq-angka']);

        return $table
            ->emptyStateIcon(Heroicon::OutlinedMicrophone)
            ->emptyStateHeading("Belum ada ujian tasmi'")
            ->emptyStateDescription("Catat ujian tasmi' setelah santri menuntaskan satu juz.")
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri.kelas', 'penguji']))
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (TasmiUjian $r): string => $r->santri->kelas->nama ?? ''),
                TextColumn::make('juz')->label('Juz')->alignEnd()->sortable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('nilai_akhir')->label('Nilai')->alignEnd()->numeric(1),
                TextColumn::make('predikat')->label('Predikat')->badge()
                    ->color(fn (TasmiUjian $r): string => $r->lulus ? 'success' : 'danger')
                    ->icon(fn (TasmiUjian $r): Heroicon => $r->lulus ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedXCircle),
                TextColumn::make('penguji.name')->label('Penguji')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('juz')->label('Juz')->options(array_combine(range(1, 30), array_map(fn (int $j): string => "Juz {$j}", range(1, 30)))),
                SelectFilter::make('lulus')->label('Hasil')->options([1 => 'Lulus', 0 => 'Belum lulus']),
            ])
            ->headerActions([
                Action::make('catat')->label("Catat ujian tasmi'")->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('tahfidz.tasmi'))
                    ->schema([
                        Pilihan::santri()->required(),
                        Grid::make(2)->schema([
                            Select::make('juz')->label('Juz')->options(array_combine(range(1, 30), array_map(fn (int $j): string => "Juz {$j}", range(1, 30))))->required(),
                            DatePicker::make('tanggal')->label('Tanggal')->default(now())->maxDate(now())->required(),
                        ]),
                        Grid::make(3)->schema([$nilai('nilai_kelancaran', 'Kelancaran'), $nilai('nilai_tajwid', 'Tajwid'), $nilai('nilai_fashahah', 'Fashahah')]),
                        Textarea::make('catatan')->label('Catatan penguji')->rows(2)->maxLength(1000),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(CatatUjianTasmi::class), Aksi::polos($data))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTasmiUjian::route('/')];
    }
}
