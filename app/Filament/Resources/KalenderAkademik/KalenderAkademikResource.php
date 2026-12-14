<?php

namespace App\Filament\Resources\KalenderAkademik;

use App\Actions\Akademik\HapusAgendaKalender;
use App\Enums\JenisKalender;
use App\Filament\Resources\KalenderAkademik\Pages\CreateAgenda;
use App\Filament\Resources\KalenderAkademik\Pages\EditAgenda;
use App\Filament\Resources\KalenderAkademik\Pages\ListAgenda;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\KalenderEvent;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Kalender Akademik (SPEC §6.1): hari efektif, libur, ujian, kegiatan.
 */
class KalenderAkademikResource extends Resource
{
    protected static ?string $model = KalenderEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Kalender Akademik';

    protected static ?string $modelLabel = 'agenda';

    protected static ?string $pluralModelLabel = 'Kalender Akademik';

    protected static ?string $slug = 'kalender-akademik';

    protected static ?string $recordTitleAttribute = 'judul';

    protected static ?int $navigationSort = 61;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Agenda')
                ->description('Agenda "Libur" tidak dihitung alpa di absensi. "Hari efektif khusus" membatalkan libur pada tanggal itu.')
                ->columns(2)
                ->schema([
                    TextInput::make('judul')
                        ->label('Judul')
                        ->placeholder('mis. Libur Maulid Nabi, Ujian Tengah Semester')
                        ->required()
                        ->maxLength(150)
                        ->columnSpanFull(),
                    Select::make('jenis')
                        ->label('Jenis')
                        ->options(JenisKalender::class)
                        ->required(),
                    Select::make('unit_id')
                        ->label('Unit')
                        ->options(fn (): array => Unit::query()->orderBy('kode')->pluck('nama', 'id')->all())
                        ->placeholder('Semua unit'),
                    DatePicker::make('tanggal_mulai')
                        ->label('Tanggal mulai')
                        ->required(),
                    DatePicker::make('tanggal_selesai')
                        ->label('Tanggal selesai')
                        ->required()
                        ->afterOrEqual('tanggal_mulai'),
                    Textarea::make('keterangan')
                        ->label('Keterangan')
                        ->maxLength(2000)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal_mulai')
            ->columns([
                TextColumn::make('tanggal_mulai')
                    ->label('Tanggal')
                    ->formatStateUsing(fn (KalenderEvent $record): string => $record->tanggal_mulai->equalTo($record->tanggal_selesai)
                        ? $record->tanggal_mulai->translatedFormat('d M Y')
                        : $record->tanggal_mulai->translatedFormat('d M').' – '.$record->tanggal_selesai->translatedFormat('d M Y'))
                    ->sortable(),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('judul')->label('Judul')->searchable()->wrap(),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Semua unit'),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(JenisKalender::class),
                SelectFilter::make('unit_id')
                    ->label('Unit')
                    ->options(fn (): array => Unit::query()->orderBy('kode')->pluck('nama', 'id')->all()),
                Filter::make('rentang')
                    ->label('Rentang tanggal')
                    ->schema([
                        DatePicker::make('dari')->label('Dari'),
                        DatePicker::make('sampai')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['dari'] ?? null, fn (Builder $q, mixed $dari) => $q->whereDate('tanggal_selesai', '>=', $dari))
                        ->when($data['sampai'] ?? null, fn (Builder $q, mixed $sampai) => $q->whereDate('tanggal_mulai', '<=', $sampai))),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('hapus')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => auth()->user()?->can('kalender.delete') ?? false)
                    ->action(fn (KalenderEvent $record) => Aksi::jalankanAtauBeritahu(app(HapusAgendaKalender::class), ['agenda_id' => $record->id], 'Agenda dihapus')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAgenda::route('/'),
            'create' => CreateAgenda::route('/tambah'),
            'edit' => EditAgenda::route('/{record}/ubah'),
        ];
    }
}
