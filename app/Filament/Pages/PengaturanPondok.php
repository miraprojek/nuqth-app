<?php

namespace App\Filament\Pages;

use App\Actions\Organisasi\UbahYayasan;
use App\Actions\Sistem\UbahPengaturan;
use App\Enums\Hari;
use App\Enums\StatusPondok;
use App\Filament\Concerns\RunsActions;
use App\Filament\Support\GrupNavigasi;
use App\Models\Yayasan;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action as FilamentAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Pengaturan Pondok (SPEC §6.15): identitas, alamat & kontak, beranda, surat & kartu,
 * rekening transfer manual, yayasan, dan istilah (SPEC §2 prinsip 6).
 *
 * @property-read Schema $form
 */
class PengaturanPondok extends Page
{
    use RunsActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Pengaturan Pondok';

    protected static ?string $title = 'Pengaturan Pondok';

    protected static ?string $slug = 'pengaturan-pondok';

    protected static ?int $navigationSort = 10;

    /** Folder unggahan identitas di disk `public` (D-020). */
    public const FOLDER_UNGGAHAN = 'pondok';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('pengaturan.view') ?? false;
    }

    public static function bolehUbah(): bool
    {
        return auth()->user()?->can('pengaturan.update') ?? false;
    }

    public function mount(): void
    {
        $settings = app(Settings::class)->all();
        $state = Arr::undot(Arr::only($settings, UbahPengaturan::kunciTerdaftar()));
        $state['yayasan'] = Arr::only(Yayasan::current()->toArray(), Yayasan::KOLOM_IDENTITAS);

        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->disabled(! self::bolehUbah())
            ->components([
                Tabs::make('pengaturan')
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make('Identitas')
                            ->icon(Heroicon::OutlinedIdentification)
                            ->columns(2)
                            ->schema([
                                TextInput::make('pondok.nama')->label('Nama pondok')->required()->maxLength(150),
                                TextInput::make('pondok.tagline')->label('Tagline')->maxLength(500),
                                TextInput::make('pondok.nama_arab')
                                    ->label('Nama pondok (Arab)')
                                    ->helperText('Tampil di halaman masuk, mis. "معهد التربية والدعوة الإسلامية".')
                                    ->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar', 'class' => 'nq-arab'])
                                    ->maxLength(200),
                                Select::make('pondok.status')->label('Status')->options(StatusPondok::class)->required(),
                                self::unggahGambar('pondok.logo', 'Logo pondok')
                                    ->helperText('PNG/JPG/SVG persegi, maks. 1 MB. Dipakai di kop, kartu, dan panel.'),
                            ]),
                        Tab::make('Alamat & Kontak')
                            ->icon(Heroicon::OutlinedMapPin)
                            ->columns(2)
                            ->schema([
                                Textarea::make('pondok.alamat')->label('Alamat lengkap')->rows(2)->maxLength(500)->columnSpanFull(),
                                TextInput::make('pondok.kota_ttd')
                                    ->label('Kota tanda tangan')
                                    ->helperText('Dipakai di rapor dan surat, mis. "Ponorogo".')
                                    ->maxLength(100),
                                TextInput::make('pondok.telepon')
                                    ->label('Telepon/WA')
                                    ->tel()
                                    ->helperText('Boleh ditulis 0812…, disimpan sebagai 62812….')
                                    ->maxLength(30),
                                TextInput::make('pondok.email')->label('Email')->email()->maxLength(150),
                            ]),
                        Tab::make('Beranda')
                            ->icon(Heroicon::OutlinedHome)
                            ->schema([
                                Textarea::make('pondok.sambutan_mudir')
                                    ->label(fn (): string => 'Sambutan '.istilah('mudir'))
                                    ->rows(6)
                                    ->maxLength(5000),
                                self::unggahGambar('pondok.foto_hero', 'Foto utama beranda')
                                    ->helperText('Dipakai di atas beranda bila slot Hero di Galeri Pondok kosong. Foto lanskap (mis. 1600×1200), maks. 1 MB. Jangan memakai foto anak tanpa izin wali.'),
                            ]),
                        Tab::make('Surat & Kartu')
                            ->icon(Heroicon::OutlinedEnvelope)
                            ->schema([
                                TextInput::make('pondok.kode_surat')
                                    ->label('Kode surat')
                                    ->helperText('Awalan nomor surat, mis. "PP-DN".')
                                    ->maxLength(30),
                                Select::make('surat.koreksi_hijriah')->label('Koreksi tanggal Hijriah di surat resmi')->required()
                                    ->options([-2 => 'Mundur 2 hari', -1 => 'Mundur 1 hari', 0 => 'Tanpa koreksi', 1 => 'Maju 1 hari', 2 => 'Maju 2 hari'])
                                    ->helperText('Dipakai bila surat tidak punya koreksi sendiri. Tanggal di rapor dan ijazah tidak berubah.'),
                                Textarea::make('pondok.janji_santri')
                                    ->label(fn (): string => 'Teks janji '.istilah('santri'))
                                    ->helperText(fn (): string => 'Dicetak di bagian belakang kartu '.istilah('santri').'.')
                                    ->rows(4)
                                    ->maxLength(3000),
                                FileUpload::make('pondok.sponsor_kartu')
                                    ->label('Logo sponsor kartu')
                                    ->helperText('Maksimal 4 logo.')
                                    ->image()
                                    ->multiple()
                                    ->maxFiles(4)
                                    ->maxSize(1024)
                                    ->disk('public')
                                    ->directory(self::FOLDER_UNGGAHAN.'/sponsor')
                                    ->visibility('public')
                                    ->reorderable(),
                            ]),
                        Tab::make('Rekening')
                            ->icon(Heroicon::OutlinedBanknotes)
                            ->schema([
                                Repeater::make('pondok.rekening')
                                    ->label(fn (): string => 'Rekening & e-wallet untuk transfer manual '.istilah('wali'))
                                    ->schema([
                                        Select::make('jenis')
                                            ->label('Jenis')
                                            ->options(['bank' => 'Bank', 'ewallet' => 'E-wallet'])
                                            ->default('bank')
                                            ->required(),
                                        TextInput::make('nama')->label('Bank/e-wallet')->placeholder('mis. BSI, BRI, DANA')->required()->maxLength(100),
                                        TextInput::make('nomor')->label('Nomor rekening')->required()->maxLength(50),
                                        TextInput::make('atas_nama')->label('Atas nama')->required()->maxLength(150),
                                    ])
                                    ->columns(4)
                                    ->maxItems(10)
                                    ->defaultItems(0)
                                    ->addActionLabel('Tambah rekening'),
                            ]),
                        Tab::make('Yayasan')
                            ->icon(Heroicon::OutlinedBuildingOffice2)
                            ->columns(2)
                            ->schema([
                                TextInput::make('yayasan.nama')->label('Nama yayasan')->maxLength(150),
                                TextInput::make('yayasan.npwp')->label('NPWP yayasan')->maxLength(30),
                                TextInput::make('yayasan.nomor_sk')->label('Nomor SK Kemenkumham / akta')->maxLength(100),
                                TextInput::make('yayasan.email')->label('Email yayasan')->email()->maxLength(150),
                                TextInput::make('yayasan.telepon')->label('Telepon yayasan')->tel()->maxLength(30),
                                self::unggahGambar('yayasan.logo', 'Logo yayasan'),
                                Textarea::make('yayasan.alamat')->label('Alamat yayasan')->rows(2)->maxLength(500)->columnSpanFull(),
                            ]),
                        Tab::make('Istilah')
                            ->icon(Heroicon::OutlinedLanguage)
                            ->columns(2)
                            ->schema([
                                TextInput::make('istilah.santri')->label('Sebutan peserta didik')->helperText('mis. "Santri" atau "Siswa".')->required()->maxLength(50),
                                TextInput::make('istilah.ustadz')->label('Sebutan pengajar')->helperText('mis. "Ustadz" atau "Guru".')->required()->maxLength(50),
                                TextInput::make('istilah.mudir')->label('Sebutan pimpinan')->helperText('mis. "Mudir" atau "Kepala Sekolah".')->required()->maxLength(50),
                                TextInput::make('istilah.wali')->label('Sebutan orang tua/wali')->helperText('mis. "Wali Santri" atau "Orang Tua".')->required()->maxLength(50),
                                TextInput::make('istilah.musyrif')->label('Sebutan pembina asrama')->helperText('mis. "Musyrif" atau "Wali Asrama".')->required()->maxLength(50),
                            ]),
                        Tab::make('Tahfidz')
                            ->icon(Heroicon::OutlinedMicrophone)
                            ->columns(2)
                            ->schema([
                                TextInput::make('tahfidz.audio_maks_menit')->label('Durasi rekaman setoran maksimal')->numeric()->minValue(1)->maxValue(30)->required()->suffix('menit')
                                    ->helperText('Perekam berhenti sendiri pada durasi ini.'),
                                TextInput::make('tahfidz.audio_maks_mb')->label('Ukuran rekaman setoran maksimal')->numeric()->minValue(1)->maxValue(12)->required()->suffix('MB')
                                    ->helperText('Batas unggah server saat ini '.ini_get('upload_max_filesize').'. Yang dipakai adalah nilai terkecil.'),
                            ]),
                        Tab::make('Potensi')
                            ->icon(Heroicon::OutlinedLightBulb)
                            ->schema([
                                Toggle::make('potensi.iq_tampil_wali')->label(istilah('wali').' boleh membaca hasil IQ')
                                    ->helperText('Bawaan mati: hasil IQ disampaikan lewat konsultasi BK. Bila dinyalakan, ringkasan dan angka IQ muncul di PDF profil yang sudah disetujui, dan setiap pembukaan tercatat di audit.'),
                            ]),
                        Tab::make('Kehadiran')
                            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                            ->columns(2)
                            ->schema([
                                CheckboxList::make('absensi.hari_sekolah')->label('Hari sekolah')->options(collect(Hari::cases())->mapWithKeys(fn (Hari $h): array => [$h->value => $h->getLabel()])->all())->columns(4)->required()->columnSpanFull()
                                    ->helperText('Hari di luar daftar ini dan hari libur kalender akademik tidak dihitung dalam absensi (tidak pernah alpa).'),
                                TextInput::make('absensi.ambang_alpa_30_hari')->label('Ambang alpa dalam 30 hari')->numeric()->minValue(1)->maxValue(30)->required()->suffix('hari'),
                                TextInput::make('absensi.ambang_alpa_beruntun')->label('Ambang alpa berturut-turut')->numeric()->minValue(1)->maxValue(30)->required()->suffix('hari efektif'),
                                TextInput::make('absensi.ambang_bolos_sesi')->label('Ambang bolos jam pelajaran (30 hari)')->numeric()->minValue(1)->maxValue(30)->required()->suffix('jam')
                                    ->helperText('Hadir harian tetapi alpa di jam pelajaran.'),
                                TextInput::make('absensi.toleransi_kembali_menit')->label('Toleransi terlambat kembali izin')->numeric()->minValue(0)->maxValue(240)->required()->suffix('menit'),
                                Repeater::make('absensi.geofence')
                                    ->label('Area pondok (geofence)')
                                    ->helperText('Absen wajah pegawai dari HP di luar area ini wajib foto + keterangan dan menunggu persetujuan. Kosong = absen wajah mandiri tidak bisa dipakai.')
                                    ->schema([
                                        TextInput::make('nama')->label('Nama area')->placeholder('mis. Kompleks putra')->required()->maxLength(100),
                                        TextInput::make('lat')->label('Lintang')->numeric()->minValue(-90)->maxValue(90)->required()
                                            ->suffixAction(
                                                FilamentAction::make('lokasiSaya')
                                                    ->label('Pakai lokasi saya')
                                                    ->tooltip('Pakai lokasi saya')
                                                    ->icon(Heroicon::OutlinedMapPin)
                                                    ->alpineClickHandler(fn (TextInput $component): string => self::skripLokasiSaya($component->getStatePath())),
                                            ),
                                        TextInput::make('lng')->label('Bujur')->numeric()->minValue(-180)->maxValue(180)->required(),
                                        TextInput::make('radius_m')->label('Radius')->numeric()->minValue(20)->maxValue(5000)->default(150)->required()->suffix('m'),
                                    ])
                                    ->itemLabel(fn (array $state): ?string => filled($state['lat'] ?? null) && filled($state['lng'] ?? null)
                                        ? ($state['nama'] ?? 'Area').' · '.($state['radius_m'] ?? '?').' m'
                                        : ($state['nama'] ?? null))
                                    ->extraItemActions([
                                        FilamentAction::make('peta')
                                            ->label('Lihat di peta')
                                            ->icon(Heroicon::OutlinedMap)
                                            ->url(fn (array $arguments, Repeater $component): ?string => self::urlPeta($component->getRawItemState($arguments['item'])), shouldOpenInNewTab: true),
                                    ])
                                    ->columns(4)
                                    ->maxItems(5)
                                    ->defaultItems(0)
                                    ->addActionLabel('Tambah area')
                                    ->columnSpanFull(),
                                TextInput::make('absensi.wajah_ambang')->label('Ambang kecocokan wajah')->numeric()->step(0.01)->minValue(0.3)->maxValue(0.7)->required()
                                    ->helperText('Jarak maksimum antar-wajah. Lebih kecil = lebih ketat. Bawaan 0,5.'),
                                TextInput::make('absensi.akurasi_gps_maks_m')->label('Akurasi GPS maksimum')->numeric()->minValue(10)->maxValue(1000)->required()->suffix('m')
                                    ->helperText('Lebih buruk dari ini dianggap mencurigakan.'),
                                TextInput::make('absensi.kecepatan_maks_kmh')->label('Kecepatan pindah maksimum')->numeric()->minValue(30)->maxValue(1000)->required()->suffix('km/jam')
                                    ->helperText('Lompatan lokasi lebih cepat dari ini ditandai curiga fake GPS.'),
                                TextInput::make('absensi.jam_batas_kedatangan')->label(fn (): string => 'Jam batas kedatangan '.istilah('santri'))->placeholder('17:00')->regex('/^([01]\d|2[0-3]):[0-5]\d$/')->required()
                                    ->helperText('Pada hari terakhir libur. Lewat jam ini dihitung terlambat.'),
                                TextInput::make('absensi.jeda_tempel_detik')->label('Jeda tempel ganda')->numeric()->minValue(5)->maxValue(3600)->required()->suffix('detik')
                                    ->helperText('Tempel kartu/wajah berulang dalam jeda ini diabaikan.'),
                                DatePicker::make('nilai.tenggat_input')->label('Tenggat input nilai semester ini')->native(false)->displayFormat('d/m/Y')->format('Y-m-d')
                                    ->helperText('Setelah tanggal ini, nilai mapel yang belum difinalkan ditandai merah di Ringkasan. Kosong = tanpa tenggat.'),
                                TextInput::make('kinerja.hari_jurnal')->label('Jendela jurnal mengajar kosong')->numeric()->minValue(1)->maxValue(60)->required()->suffix('hari')
                                    ->helperText('Sesi tanpa jurnal dalam rentang ini dihitung di Ringkasan & rapor kinerja.'),
                                TextInput::make('kurikulum.pekan_efektif')->label('Pekan efektif per semester')->numeric()->minValue(1)->maxValue(26)->required()->suffix('pekan')
                                    ->helperText('Dipakai Capaian Kurikulum untuk menghitung target pertemuan bila silabus belum menyebut target.'),
                                TextInput::make('absensi.retensi_foto_bukti_hari')->label('Simpan foto bukti absen lokasi')->numeric()->minValue(7)->maxValue(730)->required()->suffix('hari')
                                    ->helperText('Setelah itu berkas foto dihapus otomatis; catatan absen tetap.'),
                            ]),
                        Tab::make('Keuangan')
                            ->icon(Heroicon::OutlinedCalculator)
                            ->columns(2)
                            ->schema([
                                TextInput::make('keuangan.ambang_transaksi_besar')->label('Ambang transaksi besar')->numeric()->minValue(100000)->maxValue(10000000000)->required()->prefix('Rp')
                                    ->helperText('Kas keluar/masuk & jurnal umum sebesar ini atau lebih menunggu persetujuan pimpinan sebelum diposting.'),
                                TextInput::make('keuangan.batas_kas_tunai')->label('Batas simpan kas tunai')->numeric()->minValue(0)->maxValue(10000000000)->required()->prefix('Rp')
                                    ->helperText('Saldo kas tunai melebihi ini ditandai kuning di Papan Kendali (sebaiknya disetor ke bank).'),
                                TextInput::make('keuangan.hari_verifikasi_bukti')->label('Batas verifikasi bukti transfer')->numeric()->minValue(1)->maxValue(30)->required()->suffix('hari')
                                    ->helperText('Bukti transfer yang belum diverifikasi lebih lama dari ini ditandai di Papan Kendali.'),
                                Select::make('keuangan.gateway')->label('Payment gateway')->required()->native(false)
                                    ->options(['nonaktif' => 'Nonaktif', 'midtrans' => 'Midtrans', 'xendit' => 'Xendit'])
                                    ->helperText('Kunci API diisi di berkas .env server (tidak disimpan di basis data).'),
                                TextInput::make('keuangan.gateway_kedaluwarsa_jam')->label('Masa berlaku VA/QRIS')->numeric()->minValue(1)->maxValue(168)->required()->suffix('jam'),
                                TextInput::make('koperasi.batas_belanja_harian')->label(fn (): string => 'Batas belanja harian '.istilah('santri'))->numeric()->minValue(0)->maxValue(10000000)->required()->prefix('Rp')
                                    ->helperText('Berlaku di Kasir Koperasi bila tidak ada batas khusus. 0 = tanpa batas.'),
                                Toggle::make('koperasi.wajib_shift')->label('Wajib buka shift kasir')
                                    ->helperText('Bila dinyalakan, kasir koperasi tidak bisa menjual sebelum membuka shift.'),
                                Toggle::make('koperasi.wajib_pin')->label('Wajib PIN belanja')
                                    ->helperText(fn (): string => 'Bila dinyalakan, '.istilah('santri').' tanpa PIN tidak bisa membayar dengan saldo. Pembayaran tunai tidak terpengaruh.'),
                                TextInput::make('bos.batas_honor_persen_negeri')->label('Batas honor BOS (negeri)')->numeric()->minValue(0)->maxValue(100)->required()->suffix('%'),
                                TextInput::make('bos.batas_honor_persen_swasta')->label('Batas honor BOS (swasta)')->numeric()->minValue(0)->maxValue(100)->required()->suffix('%')
                                    ->helperText('Sesuaikan dengan juknis BOS terbaru; status pondok diambil dari Identitas.'),
                            ]),
                    ]),
            ]);
    }

    /** Skrip Alpine: isi lintang/bujur baris repeater dari GPS browser. */
    public static function skripLokasiSaya(string $pathLat): string
    {
        $pathLng = preg_replace('/\.lat$/', '.lng', $pathLat);

        return "if (! navigator.geolocation) { alert('Browser tidak mendukung lokasi.'); return; }"
            .' navigator.geolocation.getCurrentPosition('
            ."p => { \$wire.set('{$pathLat}', p.coords.latitude.toFixed(7)); \$wire.set('{$pathLng}', p.coords.longitude.toFixed(7)); },"
            ." e => alert('Lokasi tidak bisa dibaca: ' + e.message), { enableHighAccuracy: true, timeout: 15000 })";
    }

    /** @param  array<string, mixed>  $titik */
    public static function urlPeta(array $titik): ?string
    {
        if (! is_numeric($titik['lat'] ?? null) || ! is_numeric($titik['lng'] ?? null)) {
            return null;
        }

        return sprintf('https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=17/%1$s/%2$s', $titik['lat'], $titik['lng']);
    }

    private static function unggahGambar(string $nama, string $label): FileUpload
    {
        return FileUpload::make($nama)
            ->label($label)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'])
            ->maxSize(1024)
            ->disk('public')
            ->directory(self::FOLDER_UNGGAHAN)
            ->visibility('public');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        FilamentAction::make('save')
                            ->label('Simpan')
                            ->submit('save')
                            ->visible(self::bolehUbah())
                            ->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(self::bolehUbah(), 403);

        $state = $this->form->getState();
        $yayasan = (array) Arr::pull($state, 'yayasan', []);

        $berubah = DB::transaction(function () use ($state, $yayasan): ?bool {
            $pengaturan = $this->runAction(app(UbahPengaturan::class), ['values' => $state], 'values.');
            $identitasYayasan = $this->runAction(app(UbahYayasan::class), $yayasan, '', 'data.yayasan');

            if (! $pengaturan->isOk() || ! $identitasYayasan->isOk()) {
                return null;
            }

            return $pengaturan->warnings === [] || $identitasYayasan->warnings === [];
        });

        if ($berubah === null) {
            return;
        }

        Notification::make()
            ->title($berubah ? 'Pengaturan disimpan' : 'Tidak ada perubahan')
            ->success()
            ->send();
    }
}
