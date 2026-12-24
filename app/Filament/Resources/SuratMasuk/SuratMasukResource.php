<?php

namespace App\Filament\Resources\SuratMasuk;

use App\Actions\Surat\CatatSuratMasuk;
use App\Actions\Surat\DisposisikanSurat;
use App\Actions\Surat\TindakLanjutDisposisi;
use App\Enums\SifatSurat;
use App\Enums\StatusLayanan;
use App\Filament\Resources\SuratMasuk\Pages\ManageSuratMasuk;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\Pilihan;
use App\Models\Disposisi;
use App\Models\Divisi;
use App\Models\SuratMasuk;
use App\Support\Dokumen\BerkasPrivat;
use App\Support\Surat\AksesSurat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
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

/** Agenda surat masuk + disposisi berjenjang (SPEC §6.12). Penerima disposisi menindaklanjuti dari sini. */
class SuratMasukResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['surat_masuk']; // disposisi milik sendiri ada di Surat & Disposisi Saya
    }

    protected static ?string $model = SuratMasuk::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Surat Masuk';

    protected static ?string $modelLabel = 'surat masuk';

    protected static ?string $pluralModelLabel = 'Surat Masuk';

    protected static ?string $slug = 'layanan/surat-masuk';

    protected static ?int $navigationSort = 73;

    /** @return Builder<SuratMasuk> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<SuratMasuk> $q */
        $q = parent::getEloquentQuery();

        return AksesSurat::saringRahasia($q, Aksi::actor());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('disposisi.kepada'))
            ->emptyStateIcon(Heroicon::OutlinedInboxArrowDown)
            ->emptyStateHeading('Belum ada surat masuk')
            ->columns([
                TextColumn::make('nomor_agenda')->label('Agenda')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal_terima')->label('Diterima')->date('d/m/Y')->sortable(),
                TextColumn::make('pengirim')->label('Pengirim')->searchable()->wrap(),
                TextColumn::make('perihal')->label('Perihal')->searchable()->wrap()->description(fn (SuratMasuk $r): ?string => implode(' · ', array_filter([$r->nomor_surat, $r->klasifikasi])) ?: null),
                TextColumn::make('sifat')->label('Sifat')->badge(),
                TextColumn::make('disposisi.kepada.name')->label('Disposisi')->listWithLineBreaks()->limitList(2)->placeholder('—'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusLayanan::class),
                SelectFilter::make('sifat')->label('Sifat')->options(SifatSurat::class),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat surat masuk')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('surat.masuk'))
                    ->schema([Grid::make(2)->schema([
                        DatePicker::make('tanggal_terima')->label('Tanggal terima')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y')->required(),
                        TextInput::make('pengirim')->label('Pengirim')->required()->maxLength(191),
                        TextInput::make('nomor_surat')->label('Nomor surat')->maxLength(100),
                        DatePicker::make('tanggal_surat')->label('Tanggal surat')->native(false)->displayFormat('d/m/Y'),
                        TextInput::make('perihal')->label('Perihal')->required()->maxLength(255)->columnSpanFull(),
                        Select::make('sifat')->label('Sifat')->options(SifatSurat::class)->default(SifatSurat::Biasa->value),
                        TextInput::make('klasifikasi')->label('Klasifikasi')->maxLength(100)->datalist(['Undangan', 'Permohonan', 'Pemberitahuan', 'Edaran', 'Kerja sama']),
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
                        Textarea::make('ringkasan')->label('Ringkasan')->rows(3)->maxLength(3000)->columnSpanFull(),
                        FileUpload::make('berkas')->label('Pindaian surat (PDF atau foto, maks. 8 MB)')->disk('local')->directory(CatatSuratMasuk::FOLDER)->visibility('private')
                            ->acceptedFileTypes(BerkasPrivat::MIME)->maxSize(BerkasPrivat::MAKS_KB)->columnSpanFull(),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(CatatSuratMasuk::class), Aksi::polos($data))),
                Action::make('ekspor')->label('Ekspor agenda')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(fn (): string => route('filament.admin.surat.agenda', ['arah' => 'masuk'])),
            ])
            ->recordActions([
                Action::make('berkas')->label('Pindaian')->icon(Heroicon::OutlinedPaperClip)->color('gray')->visible(fn (SuratMasuk $r): bool => $r->berkas !== null)
                    ->url(fn (SuratMasuk $r): string => route('filament.admin.surat.masuk', $r->id), shouldOpenInNewTab: true),
                Action::make('rantai')->label('Riwayat')->icon(Heroicon::OutlinedListBullet)->color('gray')->visible(fn (SuratMasuk $r): bool => $r->disposisi->isNotEmpty())
                    ->modalHeading(fn (SuratMasuk $r): string => 'Disposisi '.$r->nomor_agenda)->modalContent(fn (SuratMasuk $r) => view('filament.pages.surat.rantai', ['disposisi' => $r->disposisi()->with(['dari', 'kepada', 'divisi'])->orderBy('id')->get()->groupBy('induk_id'), 'induk' => '']))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Action::make('disposisi')->label('Disposisi')->icon(Heroicon::OutlinedArrowUturnRight)
                    ->visible(fn (SuratMasuk $r): bool => Aksi::bisa('surat.disposisi') && $r->status !== StatusLayanan::Selesai)
                    ->schema([
                        Pilihan::pengguna('kepada', 'Kepada', banyak: true)->requiredWithout('divisi_id'),
                        Select::make('divisi_id')->label('Atau divisi')->options(fn (): array => Divisi::query()->orderBy('urutan')->pluck('nama', 'id')->all())->helperText('Diterima pejabat teratas divisi itu.'),
                        Textarea::make('instruksi')->label('Instruksi')->required()->rows(3)->maxLength(500),
                        DatePicker::make('batas_waktu')->label('Batas waktu')->minDate(now())->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->action(fn (array $data, SuratMasuk $r) => Aksi::modal(app(DisposisikanSurat::class), [...Aksi::polos(array_diff_key($data, ['kepada' => 1])), 'surat_masuk_id' => $r->id, ...(blank($data['kepada'] ?? null) ? [] : ['kepada' => array_map('intval', (array) $data['kepada'])])])),
                Action::make('tindak')->label('Tindak lanjut')->icon(Heroicon::OutlinedCheckCircle)->color('gray')
                    ->visible(fn (SuratMasuk $r): bool => $r->disposisi->contains(fn (Disposisi $d): bool => $d->kepada_user_id === auth()->id() && $d->status !== StatusLayanan::Selesai))
                    ->schema([Textarea::make('catatan')->label('Catatan tindak lanjut')->required()->rows(3)->maxLength(500)])
                    ->action(function (array $data, SuratMasuk $r): void {
                        $d = $r->disposisi->first(fn (Disposisi $d): bool => $d->kepada_user_id === auth()->id() && $d->status !== StatusLayanan::Selesai);
                        Aksi::modal(app(TindakLanjutDisposisi::class), ['disposisi_id' => $d?->id, 'catatan' => $data['catatan']]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuratMasuk::route('/')];
    }
}
