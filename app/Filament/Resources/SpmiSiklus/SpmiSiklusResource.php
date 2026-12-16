<?php

namespace App\Filament\Resources\SpmiSiklus;

use App\Actions\Mutu\MajukanTahapSpmi;
use App\Actions\Mutu\SimpanSiklusSpmi;
use App\Enums\TahapSpmi;
use App\Filament\Resources\SpmiSiklus\Pages\ManageSpmiSiklus;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\SpmiSiklus;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Siklus mutu SPMI / PPEPP (SPEC §6.9): Penetapan → Pelaksanaan → Evaluasi → Pengendalian → Peningkatan. */
class SpmiSiklusResource extends Resource
{
    protected static ?string $model = SpmiSiklus::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Siklus Mutu (SPMI)';

    protected static ?string $modelLabel = 'siklus SPMI';

    protected static ?string $pluralModelLabel = 'Siklus Mutu (SPMI)';

    protected static ?string $slug = 'mutu/spmi';

    protected static ?int $navigationSort = 67;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [
            TextInput::make('standar')->label('Standar mutu')->required()->maxLength(191),
            Textarea::make('target')->label('Target terukur')->required()->rows(2)->maxLength(500),
            TextInput::make('tahun')->label('Tahun')->numeric()->integer()->required()->default((int) date('Y')),
            Pilihan::pengguna('pj_user_id', 'Penanggung jawab'),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Seluruh pondok'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tahun', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('pj'))
            ->emptyStateIcon(Heroicon::OutlinedArrowPathRoundedSquare)
            ->emptyStateHeading('Belum ada siklus mutu')
            ->columns([
                TextColumn::make('tahun')->label('Tahun')->sortable()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('standar')->label('Standar')->searchable()->wrap()->description(fn (SpmiSiklus $record): string => $record->target),
                TextColumn::make('tahap')->label('Tahap')->badge(),
                TextColumn::make('capaian')->label('Capaian')->placeholder('—')->wrap(),
                TextColumn::make('pj.name')->label('PJ')->placeholder('—'),
            ])
            ->filters([SelectFilter::make('tahap')->label('Tahap')->options(TahapSpmi::class)])
            ->headerActions([
                Action::make('tambah')->label('Siklus baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('mutu.kelola'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanSiklusSpmi::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('maju')->label(fn (SpmiSiklus $record): string => 'Ke '.($record->tahap->berikutnya()?->getLabel() ?? ''))
                    ->icon(Heroicon::OutlinedArrowRightCircle)
                    ->visible(fn (SpmiSiklus $record): bool => $record->tahap->berikutnya() !== null && Aksi::bisa('mutu.kelola'))
                    ->modalDescription(fn (SpmiSiklus $record): string => 'Tutup tahap '.$record->tahap->getLabel().' dengan catatan hasilnya.')
                    ->schema([
                        Textarea::make('catatan')->label('Catatan tahap ini')->required()->rows(3)->maxLength(1000),
                        TextInput::make('capaian')->label('Capaian terkini (opsional)')->maxLength(500),
                    ])
                    ->action(fn (array $data, SpmiSiklus $record) => Aksi::modal(app(MajukanTahapSpmi::class), [...Aksi::polos($data), 'spmi_siklus_id' => $record->id])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (): bool => Aksi::bisa('mutu.kelola'))
                    ->fillForm(fn (SpmiSiklus $record): array => ['standar' => $record->standar, 'target' => $record->target, 'tahun' => $record->tahun,
                        'pj_user_id' => $record->pj_user_id, 'unit_id' => $record->unit_id])
                    ->schema(self::isian())
                    ->action(fn (array $data, SpmiSiklus $record) => Aksi::modal(app(SimpanSiklusSpmi::class), [...Aksi::polos($data), 'spmi_siklus_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSpmiSiklus::route('/')];
    }
}
