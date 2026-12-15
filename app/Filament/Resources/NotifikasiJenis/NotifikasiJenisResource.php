<?php

namespace App\Filament\Resources\NotifikasiJenis;

use App\Actions\Sistem\KirimContohNotifikasi;
use App\Actions\Sistem\SimpanJenisNotifikasi;
use App\Actions\Sistem\UbahPengaturan;
use App\Enums\KanalNotifikasi;
use App\Enums\PrioritasNotifikasi;
use App\Filament\Resources\NotifikasiJenis\Pages\ManageNotifikasiJenis;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\NotifikasiJenis;
use App\Support\Notifikasi\JenisBawaan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Notifikasi & Integrasi (SPEC §10, D-093…D-096): 18 jenis bawaan, kanal per jenis, jam tenang, Mode Uji WhatsApp
 * (semua pesan WA dialihkan ke nomor uji, maks. 3 contoh/jenis/hari), dan tombol "Kirim contoh".
 */
class NotifikasiJenisResource extends Resource
{
    protected static ?string $model = NotifikasiJenis::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Notifikasi & Integrasi';

    protected static ?string $modelLabel = 'jenis notifikasi';

    protected static ?string $pluralModelLabel = 'Notifikasi & Integrasi';

    protected static ?string $slug = 'sistem/notifikasi';

    protected static ?int $navigationSort = 30;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->emptyStateIcon(Heroicon::OutlinedBellAlert)
            ->emptyStateHeading('Jenis notifikasi belum dimuat')
            ->emptyStateDescription('Jalankan "php artisan db:seed --class=NotifikasiBawaanSeeder" atau kirim contoh salah satu jenis.')
            ->columns([
                TextColumn::make('nama')->label('Jenis')->description(fn (NotifikasiJenis $r): string => $r->deskripsi ?? '')->searchable()->wrap(),
                TextColumn::make('penerima')->label('Penerima')->color('gray'),
                TextColumn::make('kanal')->label('Kanal')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state): string => KanalNotifikasi::tryFrom($state)?->getLabel() ?? $state),
                TextColumn::make('prioritas')->label('Prioritas')->badge(),
                TextColumn::make('bundel_menit')->label('Bundel')->suffix(' mnt')->placeholder('—')->extraAttributes(['class' => 'nq-angka']),
                IconColumn::make('aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('pengaturan')->label('Jam tenang & Mode Uji')->icon(Heroicon::OutlinedMoon)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('notifikasi.kelola') && Aksi::bisa('pengaturan.update'))
                    ->fillForm(fn (): array => [
                        'jam_tenang_mulai' => pengaturan('notifikasi.jam_tenang_mulai', '21:00'), 'jam_tenang_selesai' => pengaturan('notifikasi.jam_tenang_selesai', '05:00'),
                        'wa_mode_uji' => (bool) pengaturan('notifikasi.wa_mode_uji', false), 'wa_nomor_uji' => pengaturan('notifikasi.wa_nomor_uji', ''),
                        'wa_contoh_per_hari' => pengaturan('notifikasi.wa_contoh_per_hari', 3), 'maks_percobaan' => pengaturan('notifikasi.maks_percobaan', 5),
                    ])
                    ->schema([
                        Section::make('Jam tenang')->description('Pesan prioritas normal ditahan dan dikirim saat jam tenang berakhir. Prioritas tinggi (UKS dirujuk/dijemput, kerusakan darurat) tetap dikirim.')
                            ->columns(2)->schema([
                                TimePicker::make('jam_tenang_mulai')->label('Mulai')->seconds(false)->required(),
                                TimePicker::make('jam_tenang_selesai')->label('Selesai')->seconds(false)->required(),
                            ]),
                        Section::make('Mode Uji WhatsApp')->description('Semua pesan WA dialihkan ke satu nomor uji, diberi awalan [UJI]. Contoh dibatasi per jenis per hari.')
                            ->columns(2)->schema([
                                Toggle::make('wa_mode_uji')->label('Aktifkan Mode Uji')->columnSpanFull(),
                                TextInput::make('wa_nomor_uji')->label('Nomor uji')->tel()->placeholder('62812xxxx'),
                                TextInput::make('wa_contoh_per_hari')->label('Maks. contoh/jenis/hari')->numeric()->minValue(1)->maxValue(20),
                                TextInput::make('maks_percobaan')->label('Maks. percobaan kirim')->numeric()->minValue(1)->maxValue(10),
                            ]),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(UbahPengaturan::class), ['values' => ['notifikasi' => [
                        'jam_tenang_mulai' => substr((string) $data['jam_tenang_mulai'], 0, 5), 'jam_tenang_selesai' => substr((string) $data['jam_tenang_selesai'], 0, 5),
                        'wa_mode_uji' => (bool) ($data['wa_mode_uji'] ?? false), 'wa_nomor_uji' => (string) ($data['wa_nomor_uji'] ?? ''),
                        'wa_contoh_per_hari' => (int) ($data['wa_contoh_per_hari'] ?? 3), 'maks_percobaan' => (int) ($data['maks_percobaan'] ?? 5),
                    ]]], 'Pengaturan notifikasi disimpan')),
                Action::make('push')->label('Notifikasi peramban')->icon(Heroicon::OutlinedComputerDesktop)->color('gray')
                    ->modalDescription('Aktifkan notifikasi Web Push di peramban/HP ini. Isi pesan tidak pernah dikirim lewat layanan push — peramban hanya diberi tahu ada pesan baru.')
                    ->modalContent(fn () => view('filament.notifikasi.push'))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
            ])
            ->recordActions([
                Action::make('contoh')->label('Kirim contoh')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('notifikasi.kelola'))
                    ->modalDescription(fn (): string => (bool) pengaturan('notifikasi.wa_mode_uji', false)
                        ? 'Mode Uji aktif: pesan dikirim ke nomor uji dengan awalan [UJI].'
                        : 'Mode Uji tidak aktif: contoh dikirim ke nomor yang Anda isi.')
                    ->schema([TextInput::make('nomor')->label('Nomor tujuan (kosong = nomor uji)')->tel()])
                    ->action(fn (array $data, NotifikasiJenis $r) => Aksi::modal(app(KirimContohNotifikasi::class), ['kode' => $r->kode, ...Aksi::polos($data)])),
                Action::make('ubah')->label('Atur')->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                    ->visible(fn (): bool => Aksi::bisa('notifikasi.kelola'))
                    ->fillForm(fn (NotifikasiJenis $r): array => ['aktif' => $r->aktif, 'kanal' => $r->kanal, 'prioritas' => $r->prioritas, 'templat' => $r->templat, 'bundel_menit' => $r->bundel_menit])
                    ->schema([Grid::make(2)->schema([
                        Toggle::make('aktif')->label('Aktif'),
                        Select::make('prioritas')->label('Prioritas')->options(PrioritasNotifikasi::class)->required(),
                        CheckboxList::make('kanal')->label('Kanal')->options(KanalNotifikasi::class)->columns(4)->required()->columnSpanFull(),
                        Textarea::make('templat')->label('Templat pesan')->rows(4)->required()->columnSpanFull()
                            ->helperText(fn (NotifikasiJenis $r): string => 'Penanda: '.implode(' ', array_map(fn (string $k): string => '{'.$k.'}', array_keys(JenisBawaan::DAFTAR[$r->kode]['contoh'] ?? []))).' {pondok}'),
                        TextInput::make('bundel_menit')->label('Bundel (menit)')->numeric()->minValue(5)->maxValue(1440)->helperText('Kosong = kirim satu per satu.'),
                    ])])
                    ->action(fn (array $data, NotifikasiJenis $r) => Aksi::modal(app(SimpanJenisNotifikasi::class), [
                        'notifikasi_jenis_id' => $r->id, 'aktif' => (bool) $data['aktif'], 'prioritas' => $data['prioritas'] instanceof BackedEnum ? $data['prioritas']->value : $data['prioritas'],
                        'kanal' => array_values(array_map(fn (mixed $k): string => $k instanceof BackedEnum ? (string) $k->value : (string) $k, $data['kanal'])),
                        'templat' => $data['templat'], 'bundel_menit' => filled($data['bundel_menit'] ?? null) ? (int) $data['bundel_menit'] : null,
                    ])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageNotifikasiJenis::route('/')];
    }
}
