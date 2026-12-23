<?php

namespace App\Filament\Resources\Divisi;

use App\Actions\Organisasi\ArsipkanOrganisasi;
use App\Actions\Organisasi\SimpanDivisi;
use App\Filament\Resources\Divisi\Pages\ManageDivisi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Divisi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Divisi pengurus pondok dan unit (Tahap 12G-1, D-219). */
class DivisiResource extends Resource
{
    protected static ?string $model = Divisi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Divisi';

    protected static ?string $modelLabel = 'divisi';

    protected static ?string $pluralModelLabel = 'Divisi';

    protected static ?string $slug = 'organisasi/divisi';

    protected static ?int $navigationSort = 55;

    public static function table(Table $table): Table
    {
        $isian = fn (): array => [
            TextInput::make('nama')->label('Nama divisi')->required()->maxLength(150),
            TextInput::make('urutan')->label('Urutan tampil')->numeric()->integer()->minValue(0)->maxValue(999)->default(0),
        ];

        return $table
            ->defaultSort('urutan')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('unit')->withCount('jabatan'))
            ->emptyStateIcon(Heroicon::OutlinedSquares2x2)
            ->emptyStateHeading('Belum ada divisi')
            ->emptyStateDescription('Buat divisi, lalu isi jabatannya di menu Jabatan & Tupoksi.')
            ->columns([
                TextColumn::make('nama')->label('Divisi')->searchable()->weight('bold'),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Pondok'),
                TextColumn::make('jabatan_count')->label('Jabatan')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('urutan')->label('Urutan')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->sortable(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Divisi baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('organisasi.kelola'))
                    ->schema(fn (): array => [...$isian(), Pilihan::penerbit()])->modalWidth('lg')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanDivisi::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (Divisi $record): bool => Aksi::bisaDiUnit('organisasi.kelola', $record->unit_id))
                    ->fillForm(fn (Divisi $record): array => $record->only(['nama', 'urutan']))->schema($isian)->modalWidth('lg')
                    ->action(fn (array $data, Divisi $record) => Aksi::modal(app(SimpanDivisi::class), [...Aksi::polos($data), 'divisi_id' => $record->id])),
                Action::make('arsipkan')->label('Arsipkan')->icon(Heroicon::OutlinedArchiveBox)->color('danger')->visible(fn (Divisi $record): bool => Aksi::bisaDiUnit('organisasi.kelola', $record->unit_id))
                    ->requiresConfirmation()->modalDescription('Hanya divisi tanpa jabatan yang bisa diarsipkan.')
                    ->action(fn (Divisi $record) => Aksi::jalankanAtauBeritahu(app(ArsipkanOrganisasi::class), ['jenis' => 'divisi', 'id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDivisi::route('/')];
    }
}
