<?php

namespace App\Filament\Resources\BankSoal;

use App\Actions\Cbt\HapusBank;
use App\Actions\Cbt\SimpanBank;
use App\Filament\Resources\BankSoal\Pages\KelolaBankSoal;
use App\Filament\Resources\BankSoal\Pages\ManageBankSoal;
use App\Filament\Resources\Soal\SoalResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\BankSoal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Bank soal CBT: wadah soal per mapel dengan 5 tipe, impor Excel, dan penguncian otomatis (Tahap 12C-1, D-146). */
class BankSoalResource extends Resource
{
    protected static ?string $model = BankSoal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Bank Soal CBT';

    protected static ?string $modelLabel = 'bank soal';

    protected static ?string $pluralModelLabel = 'Bank Soal CBT';

    protected static ?string $slug = 'cbt/bank';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 22;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('nama')->label('Nama bank')->required()->maxLength(150)->placeholder('Mis. PAS Fikih Kelas 4')->columnSpanFull(),
            Select::make('mapel_id')->label('Mata pelajaran')->options(fn (): array => SoalResource::pilihanMapel())->searchable()->required(),
            TextInput::make('tingkat')->label('Tingkat')->numeric()->minValue(1)->maxValue(12),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['mapel', 'unit', 'pemilik.user'])->withCount(['soal', 'jadwal']))
            ->emptyStateIcon(Heroicon::OutlinedRectangleStack)
            ->emptyStateHeading('Belum ada bank soal')
            ->emptyStateDescription('Buat bank untuk satu mapel, lalu tulis soal atau impor dari Excel.')
            ->recordUrl(fn (BankSoal $record): string => self::getUrl('kelola', ['record' => $record]))
            ->columns([
                TextColumn::make('nama')->label('Bank')->searchable()->weight('semibold')->wrap()->description(fn (BankSoal $r): string => $r->mapel->nama.' · '.$r->unit->kode),
                TextColumn::make('tingkat')->label('Tingkat')->placeholder('—')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->toggleable(),
                TextColumn::make('soal_count')->label('Soal')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('jadwal_count')->label('Jadwal')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('pemilik.user.name')->label('Pemilik')->placeholder('—')->toggleable(),
                TextColumn::make('dikunci_pada')->label('Status')->badge()
                    ->state(fn (BankSoal $r): string => $r->terkunci() ? 'Terkunci' : ($r->is_aktif ? 'Bisa diubah' : 'Nonaktif'))
                    ->color(fn (BankSoal $r): string => $r->terkunci() ? 'warning' : ($r->is_aktif ? 'success' : 'gray'))
                    ->icon(fn (BankSoal $r): Heroicon => $r->terkunci() ? Heroicon::OutlinedLockClosed : ($r->is_aktif ? Heroicon::OutlinedPencilSquare : Heroicon::OutlinedNoSymbol)),
            ])
            ->filters([SelectFilter::make('mapel_id')->label('Mapel')->options(fn (): array => SoalResource::pilihanMapel())->searchable()])
            ->recordActions([
                EditAction::make()->label('Ubah')->successNotification(null)
                    ->using(fn (BankSoal $record, array $data) => Aksi::modal(app(SimpanBank::class), [...Aksi::polos($data), 'bank_soal_id' => $record->id])->subject),
                Action::make('hapus')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()
                    ->modalDescription('Bank dan soalnya diarsipkan. Bank yang dipakai jadwal tidak dapat dihapus.')
                    ->visible(fn (BankSoal $record): bool => Aksi::bisa('bank_soal.kelola') && ! $record->terkunci())
                    ->action(fn (BankSoal $record) => Aksi::jalankanAtauBeritahu(app(HapusBank::class), ['bank_soal_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBankSoal::route('/'), 'kelola' => KelolaBankSoal::route('/{record}')];
    }
}
