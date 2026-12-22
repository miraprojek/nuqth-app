<?php

namespace App\Filament\Resources\ArsipIjazah;

use App\Actions\Ijazah\ArsipkanIjazahUmum;
use App\Actions\Ijazah\VerifikasiIjazahUmum;
use App\Enums\JenisIjazah;
use App\Filament\Resources\ArsipIjazah\Pages\ManageArsipIjazah;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Alumni;
use App\Models\Ijazah;
use App\Models\Santri;
use App\Support\Dokumen\BerkasPrivat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Arsip ijazah: pondok yang sudah terbit dan scan ijazah umum yang diverifikasi TU (Tahap 12D-2). */
class ArsipIjazahResource extends Resource
{
    protected static ?string $model = Ijazah::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationParentItem = 'Pengajuan Ijazah';

    protected static ?string $navigationLabel = 'Arsip Ijazah';

    protected static ?string $modelLabel = 'ijazah';

    protected static ?string $pluralModelLabel = 'Arsip Ijazah';

    protected static ?string $slug = 'arsip-ijazah';

    protected static ?int $navigationSort = 30;

    /** @return list<Component> */
    private static function isianNomor(): array
    {
        return [
            TextInput::make('serial_no')->label('Nomor seri ijazah')->required()->maxLength(80),
            TextInput::make('nomor_skl')->label('Nomor SKL')->maxLength(80)->helperText('Kosong = diambil dari SKL di aplikasi bila ada.'),
            DatePicker::make('tanggal_lulus')->label('Tanggal lulus')->required()->native(false)->displayFormat('d/m/Y')->maxDate(now()),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri', 'alumni', 'unit', 'verifikasi']))
            ->emptyStateIcon(Heroicon::OutlinedArchiveBox)->emptyStateHeading('Belum ada ijazah')
            ->emptyStateDescription('Ijazah pondok muncul setelah disetujui pimpinan. Ijazah umum diunggah lewat tombol Arsipkan ijazah umum.')
            ->columns([
                TextColumn::make('pemilik')->label('Pemilik')->state(fn (Ijazah $r): string => (string) ($r->santri->nama ?? $r->alumni?->nama))->description(fn (Ijazah $r): string => $r->unit->nama),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('serial_no')->label('Nomor seri')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal_lulus')->label('Lulus')->date('d/m/Y')->sortable(),
                TextColumn::make('diverifikasi_pada')->label('Verifikasi')->badge()->state(fn (Ijazah $r): string => $r->diverifikasi_pada === null ? 'Menunggu' : 'Terverifikasi')
                    ->color(fn (string $state): string => $state === 'Menunggu' ? 'warning' : 'success')
                    ->icon(fn (string $state): Heroicon => $state === 'Menunggu' ? Heroicon::Clock : Heroicon::CheckCircle)
                    ->description(fn (Ijazah $r): ?string => $r->dokumen_verifikasi_id === null ? null : $r->verifikasi->kode),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(JenisIjazah::class),
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                TernaryFilter::make('terverifikasi')->label('Terverifikasi')->nullable()->attribute('diverifikasi_pada'),
            ])
            ->headerActions([
                Action::make('arsipkan')->label('Arsipkan ijazah umum')->icon(Heroicon::OutlinedArrowUpTray)->visible(fn (): bool => Aksi::bisa('ijazah.arsip'))->modalWidth('3xl')
                    ->modalDescription('Scan ijazah dari Dinas atau Kementerian. Berkas disimpan privat dan hanya bisa dibuka petugas berizin serta pemiliknya.')
                    ->schema([Grid::make(2)->schema([
                        Select::make('santri_id')->label(istilah('santri').' lulus')->searchable()->requiredWithout('alumni_id')
                            ->getSearchResultsUsing(fn (string $search): array => Santri::query()->where(fn ($q) => $q->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))->orderBy('nama')->limit(30)->pluck('nama', 'id')->all())
                            ->getOptionLabelUsing(fn (mixed $value): ?string => Santri::query()->find($value)?->nama),
                        Select::make('alumni_id')->label('atau alumni lama tanpa data '.mb_strtolower(istilah('santri')))->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => Alumni::query()->whereNull('santri_id')->where('nama', 'like', "%{$search}%")->orderBy('nama')->limit(30)->get()->mapWithKeys(fn (Alumni $a): array => [$a->id => "{$a->nama} ({$a->angkatan})"])->all())
                            ->getOptionLabelUsing(fn (mixed $value): ?string => Alumni::query()->find($value)?->nama),
                        Select::make('unit_id')->label('Unit penerbit')->options(fn (): array => Pilihan::unit())->required(),
                        ...self::isianNomor(),
                        FileUpload::make('berkas_path')->label('Scan ijazah (PDF/JPG/PNG, maks. 8 MB)')->required()->disk('local')->directory(BerkasPrivat::FOLDER)->visibility('private')
                            ->storeFileNamesIn('nama_asli')->acceptedFileTypes(BerkasPrivat::MIME)->maxSize(BerkasPrivat::MAKS_KB)->columnSpanFull(),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(ArsipkanIjazahUmum::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('buka')->label('Buka')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (Ijazah $r): string => $r->jenis === JenisIjazah::Pondok ? route('filament.admin.ijazah.cetak', ['ijazah' => $r->id]) : route('filament.admin.ijazah.berkas', ['berkas' => (int) $r->alumni_berkas_id]), shouldOpenInNewTab: true),
                Action::make('verifikasi')->label('Verifikasi')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (Ijazah $r): bool => $r->jenis === JenisIjazah::Umum && $r->diverifikasi_pada === null && Aksi::bisa('ijazah.arsip'))
                    ->modalDescription('Cocokkan nomor seri, nomor SKL, dan tanggal lulus dengan ijazah asli. Setelah diverifikasi, arsip mendapat kode QR dan tidak bisa diganti.')
                    ->fillForm(fn (Ijazah $r): array => ['serial_no' => $r->serial_no, 'nomor_skl' => $r->nomor_skl, 'tanggal_lulus' => $r->tanggal_lulus->toDateString()])
                    ->schema(self::isianNomor())
                    ->action(fn (array $data, Ijazah $r) => Aksi::modal(app(VerifikasiIjazahUmum::class), ['ijazah_id' => $r->id, ...Aksi::polos($data)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageArsipIjazah::route('/')];
    }
}
