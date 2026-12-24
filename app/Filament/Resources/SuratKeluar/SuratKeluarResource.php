<?php

namespace App\Filament\Resources\SuratKeluar;

use App\Actions\Surat\BatalkanSuratKeluar;
use App\Actions\Surat\BuatSuratKeluar;
use App\Actions\Surat\TerbitkanSuratKeluar;
use App\Enums\JenisSurat;
use App\Enums\StatusLayanan;
use App\Filament\Resources\SuratKeluar\Pages\ManageSuratKeluar;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\SuratKeluar;
use App\Models\SuratTemplate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Surat keluar bernomor otomatis 001/KODE/BULAN_ROMAWI/TAHUN (D-097) dari templat (mis. surat keterangan
 * santri), PDF ber-QR verifikasi publik /verifikasi/{kode}. Draf → terbit → (batal dengan alasan).
 */
class SuratKeluarResource extends Resource
{
    protected static ?string $model = SuratKeluar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Surat Keluar';

    protected static ?string $modelLabel = 'surat keluar';

    protected static ?string $pluralModelLabel = 'Surat Keluar';

    protected static ?string $slug = 'layanan/surat-keluar';

    protected static ?int $navigationSort = 74;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            Select::make('surat_template_id')->label('Templat')->live()->placeholder('Tanpa templat (tulis bebas)')
                ->options(fn (): array => SuratTemplate::query()->where('aktif', true)->orderBy('nama')->pluck('nama', 'id')->all()),
            Pilihan::santri('santri_id', label: istilah('santri').' (untuk surat keterangan)'),
            TextInput::make('kode')->label('Kode klasifikasi')->maxLength(20)->placeholder('mis. SKS')
                ->helperText('Huruf besar/angka. Dari templat bila kosong.')->required(fn (Get $get): bool => blank($get('surat_template_id'))),
            DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())->native(false)->displayFormat('d/m/Y')->required(),
            TextInput::make('tujuan')->label('Kepada')->required()->maxLength(191),
            TextInput::make('perihal')->label('Perihal')->maxLength(255)->required(fn (Get $get): bool => blank($get('surat_template_id'))),
            Textarea::make('isi')->label('Isi surat')->rows(8)->maxLength(20000)->columnSpanFull()
                ->helperText('Kosongkan untuk memakai isi templat. Penanda: {nama_santri} {nis} {kelas} {ttl} {alamat} {nama_wali} {tanggal} {pondok}.')
                ->required(fn (Get $get): bool => blank($get('surat_template_id'))),
            TextInput::make('penandatangan_nama')->label('Nama penanda tangan')->maxLength(150),
            TextInput::make('penandatangan_jabatan')->label('Jabatan')->maxLength(150)->placeholder(istilah('mudir')),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->where('jenis_surat', JenisSurat::Umum->value))
            ->emptyStateIcon(Heroicon::OutlinedPaperAirplane)
            ->emptyStateHeading('Belum ada surat keluar')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->placeholder('(draf)')->searchable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('perihal')->label('Perihal')->searchable()->wrap()->description(fn (SuratKeluar $r): string => 'Kepada: '.$r->tujuan),
                TextColumn::make('kode_verifikasi')->label('Kode QR')->fontFamily('mono')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusLayanan::class)])
            ->headerActions([
                Action::make('buat')->label('Buat surat')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('surat.keluar'))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data) => Aksi::modal(app(BuatSuratKeluar::class), [...Aksi::polos($data), 'kode' => isset($data['kode']) ? strtoupper((string) $data['kode']) : null], 'Draf surat disimpan')),
            ])
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (SuratKeluar $r): string => route('filament.admin.layanan.surat-keluar', $r->id), shouldOpenInNewTab: true),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (SuratKeluar $r): bool => $r->status === StatusLayanan::Draf && Aksi::bisa('surat.keluar'))
                    ->fillForm(fn (SuratKeluar $r): array => $r->only(['surat_template_id', 'santri_id', 'kode', 'tanggal', 'tujuan', 'perihal', 'isi', 'penandatangan_nama', 'penandatangan_jabatan', 'unit_id']))
                    ->schema(self::isian())->modalWidth('4xl')
                    ->action(fn (array $data, SuratKeluar $r) => Aksi::modal(app(BuatSuratKeluar::class), [...Aksi::polos($data), 'surat_keluar_id' => $r->id, 'kode' => isset($data['kode']) ? strtoupper((string) $data['kode']) : null])),
                Action::make('terbitkan')->label('Terbitkan')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (SuratKeluar $r): bool => $r->status === StatusLayanan::Draf && Aksi::bisa('surat.keluar'))
                    ->requiresConfirmation()->modalDescription('Nomor surat dan kode QR verifikasi dibuat sekarang dan tidak dapat diubah.')
                    ->action(fn (SuratKeluar $r) => Aksi::jalankanAtauBeritahu(app(TerbitkanSuratKeluar::class), ['surat_keluar_id' => $r->id])),
                Action::make('batal')->label('Batalkan')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (SuratKeluar $r): bool => in_array($r->status, [StatusLayanan::Draf, StatusLayanan::Terbit], true) && Aksi::bisa('surat.keluar'))
                    ->schema([Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(255)])
                    ->modalDescription('Surat terbit yang dibatalkan akan tampil "dibatalkan" di halaman verifikasi QR.')
                    ->action(fn (array $data, SuratKeluar $r) => Aksi::modal(app(BatalkanSuratKeluar::class), ['surat_keluar_id' => $r->id, 'alasan' => $data['alasan']])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuratKeluar::route('/')];
    }
}
