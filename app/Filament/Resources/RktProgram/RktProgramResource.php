<?php

namespace App\Filament\Resources\RktProgram;

use App\Accounting\Rupiah;
use App\Actions\Mutu\PerbaruiProgresRkt;
use App\Actions\Mutu\SimpanRktProgram;
use App\Enums\StatusRkt;
use App\Filament\Resources\RktProgram\Pages\ManageRktProgram;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\RktProgram;
use App\Mutu\Bidang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Rencana Kerja Tahunan (SPEC §6.9): program per bidang, PJ, anggaran vs realisasi (rupiah), progres & status. */
class RktProgramResource extends Resource
{
    protected static ?string $model = RktProgram::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Rencana Kerja Tahunan';

    protected static ?string $modelLabel = 'program RKT';

    protected static ?string $pluralModelLabel = 'Rencana Kerja Tahunan';

    protected static ?string $slug = 'mutu/rkt';

    protected static ?int $navigationSort = 62;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('nama')->label('Nama program')->required()->maxLength(191)->columnSpanFull(),
            Select::make('bidang')->label('Bidang')->options(Bidang::DAFTAR)->required(),
            TextInput::make('tahun')->label('Tahun')->numeric()->integer()->required()->default((int) date('Y')),
            Pilihan::pengguna('pj_user_id', 'Penanggung jawab'),
            TextInput::make('anggaran')->label('Anggaran (Rp)')->numeric()->integer()->minValue(0)->default(0)->prefix('Rp'),
            DatePicker::make('mulai')->label('Mulai')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('selesai')->label('Selesai')->native(false)->displayFormat('d/m/Y'),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Seluruh pondok'),
            TextInput::make('indikator')->label('Indikator keberhasilan')->maxLength(500)->columnSpanFull(),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $d = Aksi::polos($data);
        foreach (['mulai', 'selesai'] as $k) {
            if (isset($d[$k])) {
                $d[$k] = substr((string) $d[$k], 0, 10);
            }
        }
        $d['anggaran'] = (int) ($d['anggaran'] ?? 0);

        return $d;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tahun', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pj', 'unit']))
            ->emptyStateIcon(Heroicon::OutlinedFlag)
            ->emptyStateHeading('Belum ada program RKT')
            ->emptyStateDescription('Susun program kerja tahunan per bidang lengkap dengan PJ dan anggarannya.')
            ->columns([
                TextColumn::make('tahun')->label('Tahun')->sortable()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('nama')->label('Program')->searchable()->wrap()->description(fn (RktProgram $record): ?string => $record->indikator),
                TextColumn::make('bidang')->label('Bidang')->formatStateUsing(fn (string $state): string => Bidang::DAFTAR[$state] ?? $state),
                TextColumn::make('pj.name')->label('PJ')->placeholder('—'),
                TextColumn::make('anggaran')->label('Anggaran')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->formatStateUsing(fn (int $state): string => Rupiah::format($state)),
                TextColumn::make('realisasi')->label('Realisasi')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->formatStateUsing(fn (int $state): string => Rupiah::format($state)),
                TextColumn::make('progres')->label('Progres')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->formatStateUsing(fn (int $state): string => $state.'%'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('bidang')->label('Bidang')->options(Bidang::DAFTAR),
                SelectFilter::make('status')->label('Status')->options(StatusRkt::class),
            ])
            ->headerActions([
                Action::make('tambah')->label('Program baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('mutu.kelola'))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanRktProgram::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('progres')->label('Progres')->icon(Heroicon::OutlinedChartBar)
                    ->visible(fn (RktProgram $record): bool => Aksi::bisa('mutu.kelola') || $record->pj_user_id === auth()->id())
                    ->fillForm(fn (RktProgram $record): array => ['progres' => $record->progres, 'realisasi' => $record->realisasi, 'status' => $record->status, 'catatan' => $record->catatan])
                    ->schema([
                        TextInput::make('progres')->label('Progres (%)')->numeric()->integer()->minValue(0)->maxValue(100)->required()->suffix('%'),
                        TextInput::make('realisasi')->label('Realisasi anggaran (Rp)')->numeric()->integer()->minValue(0)->prefix('Rp'),
                        Select::make('status')->label('Status (kosong = otomatis dari progres)')->options(StatusRkt::class),
                        TextInput::make('catatan')->label('Catatan')->maxLength(500),
                    ])
                    ->action(fn (array $data, RktProgram $record) => Aksi::modal(app(PerbaruiProgresRkt::class), [...Aksi::polos($data), 'rkt_program_id' => $record->id])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (): bool => Aksi::bisa('mutu.kelola'))
                    ->fillForm(fn (RktProgram $record): array => ['nama' => $record->nama, 'bidang' => $record->bidang, 'tahun' => $record->tahun, 'pj_user_id' => $record->pj_user_id,
                        'anggaran' => $record->anggaran, 'mulai' => $record->mulai?->toDateString(), 'selesai' => $record->selesai?->toDateString(),
                        'unit_id' => $record->unit_id, 'indikator' => $record->indikator])
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data, RktProgram $record) => Aksi::modal(app(SimpanRktProgram::class), [...self::input($data), 'rkt_program_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRktProgram::route('/')];
    }
}
