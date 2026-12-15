<?php

namespace App\Filament\Resources\Rapat;

use App\Actions\Komunikasi\Rapat\CatatNotulen;
use App\Actions\Komunikasi\Rapat\KirimUndanganRapat;
use App\Actions\Komunikasi\Rapat\SimpanRapat;
use App\Enums\StatusLayanan;
use App\Filament\Resources\Rapat\Pages\ManageRapat;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Rapat;
use App\Models\RapatPeserta;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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

/** Rapat: undangan (in-app/WA/push), daftar hadir, notulen, dan tindak lanjut ber-PJ & tenggat (SPEC §6.12). */
class RapatResource extends Resource
{
    protected static ?string $model = Rapat::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Rapat';

    protected static ?string $modelLabel = 'rapat';

    protected static ?string $pluralModelLabel = 'Rapat';

    protected static ?string $slug = 'layanan/rapat';

    protected static ?int $navigationSort = 76;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('judul')->label('Judul')->required()->maxLength(191)->columnSpanFull(),
            DateTimePicker::make('mulai')->label('Mulai')->seconds(false)->native(false)->required(),
            DateTimePicker::make('selesai')->label('Selesai')->seconds(false)->native(false),
            TextInput::make('tempat')->label('Tempat')->maxLength(150),
            Pilihan::pengguna('pimpinan_id', 'Pimpinan rapat'),
            Pilihan::pengguna('peserta', 'Peserta', banyak: true)->required()->columnSpanFull(),
            Textarea::make('agenda')->label('Agenda')->rows(4)->maxLength(5000)->columnSpanFull(),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('mulai', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pimpinan', 'peserta.user'])->withCount('peserta'))
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->emptyStateHeading('Belum ada rapat')
            ->columns([
                TextColumn::make('judul')->label('Rapat')->searchable()->wrap()->description(fn (Rapat $r): ?string => $r->tempat),
                TextColumn::make('mulai')->label('Waktu')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('pimpinan.name')->label('Pimpinan')->placeholder('—'),
                TextColumn::make('peserta_count')->label('Peserta')->extraAttributes(['class' => 'nq-angka'])->alignEnd(),
                TextColumn::make('undangan_dikirim_pada')->label('Undangan')->since()->placeholder('Belum dikirim'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusLayanan::class)])
            ->headerActions([
                Action::make('jadwalkan')->label('Jadwalkan rapat')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('rapat.kelola'))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanRapat::class), [...Aksi::polos($data), 'peserta' => array_map('intval', (array) $data['peserta'])])),
            ])
            ->recordActions([
                Action::make('undang')->label('Kirim undangan')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                    ->visible(fn (Rapat $r): bool => Aksi::bisa('rapat.kelola') && $r->status !== StatusLayanan::Selesai)
                    ->requiresConfirmation()
                    ->action(fn (Rapat $r) => Aksi::jalankanAtauBeritahu(app(KirimUndanganRapat::class), ['rapat_id' => $r->id])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (Rapat $r): bool => Aksi::bisa('rapat.kelola') && $r->status !== StatusLayanan::Selesai)
                    ->fillForm(fn (Rapat $r): array => [...$r->only(['judul', 'mulai', 'selesai', 'tempat', 'pimpinan_id', 'agenda', 'unit_id']), 'peserta' => $r->peserta->pluck('user_id')->all()])
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data, Rapat $r) => Aksi::modal(app(SimpanRapat::class), [...Aksi::polos($data), 'rapat_id' => $r->id, 'peserta' => array_map('intval', (array) $data['peserta'])])),
                Action::make('notulen')->label('Notulen')->icon(Heroicon::OutlinedDocumentText)
                    ->visible(fn (): bool => Aksi::bisa('rapat.kelola'))
                    ->fillForm(fn (Rapat $r): array => ['notulen' => $r->notulen, 'hadir' => $r->peserta->where('hadir', true)->pluck('user_id')->all()])
                    ->schema(fn (Rapat $r): array => [
                        CheckboxList::make('hadir')->label('Daftar hadir')->columns(3)
                            ->options($r->peserta->mapWithKeys(fn (RapatPeserta $p): array => [$p->user_id => $p->user->name ?? '#'.$p->user_id])->all()),
                        Textarea::make('notulen')->label('Notulen')->required()->rows(8)->maxLength(20000),
                        Repeater::make('tindak_lanjut')->label('Tindak lanjut')->defaultItems(0)->columns(2)->schema([
                            TextInput::make('uraian')->label('Uraian')->required()->maxLength(500)->columnSpanFull(),
                            Pilihan::pengguna('pj_id', 'Penanggung jawab'),
                            DatePicker::make('tenggat')->label('Tenggat')->native(false)->displayFormat('d/m/Y'),
                        ]),
                    ])->modalWidth('4xl')
                    ->action(fn (array $data, Rapat $r) => Aksi::modal(app(CatatNotulen::class), [
                        'rapat_id' => $r->id, 'notulen' => $data['notulen'], 'hadir' => array_map('intval', (array) ($data['hadir'] ?? [])),
                        'tindak_lanjut' => array_values(array_map(fn (array $t): array => Aksi::polos($t), (array) ($data['tindak_lanjut'] ?? []))),
                    ], 'Notulen disimpan')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRapat::route('/')];
    }
}
