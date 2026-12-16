<?php

namespace App\Filament\Resources\PortofolioPegawai;

use App\Actions\Kinerja\SimpanPortofolio;
use App\Filament\Resources\PortofolioPegawai\Pages\ManagePortofolioPegawai;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Kinerja\PegawaiAktor;
use App\Models\PortofolioPegawai;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Portofolio pegawai: pelatihan, karya, prestasi, sertifikat, publikasi (SPEC §6.8). Pegawai melihat & mengisi miliknya. */
class PortofolioPegawaiResource extends Resource
{
    protected static ?string $model = PortofolioPegawai::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Portofolio';

    protected static ?string $modelLabel = 'portofolio';

    protected static ?string $pluralModelLabel = 'Portofolio Pegawai';

    protected static ?string $slug = 'kinerja/portofolio';

    protected static ?int $navigationSort = 46;

    private static function semuaPegawai(): bool
    {
        return Aksi::bisa('kinerja.view') || Aksi::bisa('kinerja.verifikasi');
    }

    /** @return array<int, Component> */
    private static function isian(bool $pilihPegawai): array
    {
        return array_values(array_filter([
            $pilihPegawai ? Select::make('pegawai_id')->label('Pegawai (kosong = saya)')->options(fn (): array => Pilihan::pegawai(false))->searchable() : null,
            Select::make('jenis')->label('Jenis')->options(SimpanPortofolio::JENIS)->required(),
            TextInput::make('judul')->label('Judul')->required()->maxLength(191),
            DatePicker::make('tanggal')->label('Tanggal')->native(false)->displayFormat('d/m/Y'),
            TextInput::make('penyelenggara')->label('Penyelenggara / penerbit')->maxLength(150),
            FileUpload::make('berkas')->label('Bukti (PDF/gambar, maks. 5 MB)')->disk('local')->directory('kinerja/portofolio')->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(5120),
            TextInput::make('keterangan')->label('Keterangan')->maxLength(500),
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $d = Aksi::polos($data);
        if (isset($d['tanggal'])) {
            $d['tanggal'] = substr((string) $d['tanggal'], 0, 10);
        }

        return $d;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('pegawai.user')
                ->when(! self::semuaPegawai(), fn (Builder $q) => $q->where('pegawai_id', PegawaiAktor::id(Aksi::actor()) ?? 0)))
            ->emptyStateIcon(Heroicon::OutlinedTrophy)
            ->emptyStateHeading('Portofolio masih kosong')
            ->emptyStateDescription('Catat pelatihan, sertifikat, karya, dan prestasi sebagai bahan penilaian kinerja.')
            ->columns([
                TextColumn::make('pegawai.user.name')->label('Pegawai')->searchable()->visible(fn (): bool => self::semuaPegawai()),
                TextColumn::make('jenis')->label('Jenis')->formatStateUsing(fn (string $state): string => SimpanPortofolio::JENIS[$state] ?? $state)->badge(),
                TextColumn::make('judul')->label('Judul')->searchable()->wrap(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('penyelenggara')->label('Penyelenggara')->placeholder('—')->toggleable(),
            ])
            ->filters([SelectFilter::make('jenis')->label('Jenis')->options(SimpanPortofolio::JENIS)])
            ->headerActions([
                Action::make('tambah')->label('Tambah portofolio')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('kinerja.verifikasi') || (Aksi::bisa('kinerja.mandiri') && PegawaiAktor::id(Aksi::actor()) !== null))
                    ->schema(fn (): array => self::isian(Aksi::bisa('kinerja.verifikasi')))
                    ->action(fn (array $data) => Aksi::modal(app(SimpanPortofolio::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (PortofolioPegawai $record): bool => Aksi::bisa('kinerja.verifikasi') || $record->pegawai_id === PegawaiAktor::id(Aksi::actor()))
                    ->fillForm(fn (PortofolioPegawai $record): array => ['jenis' => $record->jenis, 'judul' => $record->judul, 'tanggal' => $record->tanggal?->toDateString(),
                        'penyelenggara' => $record->penyelenggara, 'berkas' => $record->berkas, 'keterangan' => $record->keterangan])
                    ->schema(self::isian(false))
                    ->action(fn (array $data, PortofolioPegawai $record) => Aksi::modal(app(SimpanPortofolio::class), [...self::input($data), 'portofolio_pegawai_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePortofolioPegawai::route('/')];
    }
}
