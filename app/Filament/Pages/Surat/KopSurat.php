<?php

namespace App\Filament\Pages\Surat;

use App\Actions\Surat\AturNomorAwal;
use App\Actions\Surat\SimpanProfilSurat;
use App\Enums\JenisSurat;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\SuratProfil;
use App\Support\AksesUnit;
use App\Support\Surat\LogoSurat;
use App\Support\Surat\PenomoranSurat;
use App\Support\Surat\ProfilSurat;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Kop, logo, kode, pola nomor, dan penandatangan surat resmi per penerbit (Tahap 12G-2, D-224).
 *
 * @property-read Schema $form
 */
class KopSurat extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Kop & Nomor Surat';

    protected static ?string $title = 'Kop & Nomor Surat';

    protected static ?string $slug = 'surat/kop';

    protected static ?int $navigationSort = 72;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Aksi::bisa('surat_resmi.profil');
    }

    public function mount(): void
    {
        $this->isi(array_key_first(self::penerbit()));
    }

    /** @return array<string, string> kunci 'pondok' atau id unit */
    private static function penerbit(): array
    {
        return (AksesUnit::ids(Aksi::actor()) === null ? ['pondok' => 'Pondok'] : []) + Pilihan::unit();
    }

    private static function unitId(mixed $penerbit): ?int
    {
        return is_numeric($penerbit) ? (int) $penerbit : null;
    }

    private function isi(string|int|null $penerbit): void
    {
        abort_if($penerbit === null, 403);
        abort_unless(AksesUnit::boleh(Aksi::actor(), self::unitId($penerbit)), 403);
        $p = ProfilSurat::untuk(self::unitId($penerbit));
        $ada = SuratProfil::query()->withoutGlobalScope('unit')->where('kunci', $p['kunci'])->first();
        $this->form->fill([
            'penerbit' => (string) $penerbit, 'kode_surat_lembaga' => $p['kode'], 'yayasan' => $p['yayasan'], 'lembaga' => $p['lembaga'], 'subjudul' => $p['subjudul'], 'identitas_izin' => $p['identitas_izin'], 'alamat' => $p['alamat'],
            'telepon' => $p['telepon'], 'surel' => $p['surel'], 'laman' => $p['laman'], 'kota' => $p['kota'], 'pakai_logo_yayasan' => (bool) $ada?->pakai_logo_yayasan, 'logo_unggah' => null, 'pola_nomor' => $p['pola'], 'kode_jenis' => $p['kode_jenis'],
            'penandatangan_pegawai_id' => $p['penandatangan']['pegawai_id'], 'penandatangan_nama' => $p['penandatangan']['pegawai_id'] === null ? $p['penandatangan']['nama'] : null,
            'penandatangan_jabatan' => $p['penandatangan']['jabatan'], 'penandatangan_nomor' => $p['penandatangan']['pegawai_id'] === null ? $p['penandatangan']['nomor'] : null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $teks = fn (string $nama, string $label, int $maks = 150): TextInput => TextInput::make($nama)->label($label)->maxLength($maks)->live(onBlur: true);

        return $schema->statePath('data')->components([
            Section::make()->schema([
                Select::make('penerbit')->label('Penerbit surat')->options(fn (): array => self::penerbit())->required()->selectablePlaceholder(false)->live()->extraFieldWrapperAttributes(['data-nq-tur' => 'kop-penerbit'])
                    ->afterStateUpdated(fn (mixed $state) => $this->isi($state)),
                View::make('filament.pages.surat.kop-pratinjau')->viewData(['pratinjau' => fn (): array => $this->pratinjau()]),
            ]),
            Section::make('Identitas di kop')->columns(2)->schema([
                $teks('yayasan', 'Nama yayasan'), $teks('lembaga', 'Nama lembaga')->required(), $teks('subjudul', 'Subjudul (opsional)'),
                $teks('identitas_izin', 'NSP/piagam atau NPSN/akreditasi', 200)->placeholder('mis. NPSN 20512345 · Terakreditasi A'),
                $teks('alamat', 'Alamat', 300)->columnSpanFull(), $teks('telepon', 'Telepon/WA', 30)->regex('/^[0-9+() \-]*$/'), $teks('surel', 'Surel')->email(), $teks('laman', 'Laman'), $teks('kota', 'Kota penetapan', 100)->required(),
            ]),
            Section::make('Logo')->columns(2)->schema([
                FileUpload::make('logo_unggah')->label('Logo penerbit (PNG/JPG, maks. 1 MB)')->disk('local')->directory(LogoSurat::FOLDER)->visibility('private')->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(1024)
                    ->helperText('Kosongkan bila tidak diganti. Surat yang sudah sah tetap memakai logo lamanya.'),
                Toggle::make('pakai_logo_yayasan')->label('Tampilkan dua logo')->helperText('Logo yayasan di kiri, logo penerbit di kanan.')->inline(false)->live(),
            ]),
            Section::make('Kode dan pola nomor')->columns(2)->extraAttributes(['data-nq-tur' => 'kop-nomor'])->schema([
                $teks('kode_surat_lembaga', 'Kode lembaga', 20)->required()->regex('/^[A-Za-z0-9][A-Za-z0-9.\-]*$/')->helperText('Harus berbeda dari penerbit lain. Perubahan hanya berlaku untuk surat berikutnya.'),
                $teks('pola_nomor', 'Pola nomor', 80)->required()->helperText('Wajib memuat {urut:3} {kode_jenis} {kode_lembaga} {tahun}. Boleh ditambah {bulan_romawi} atau {bulan}.'),
                ...array_map(fn (JenisSurat $j): TextInput => $teks("kode_jenis.{$j->value}", "Kode {$j->getLabel()}", 20)->required()->regex('/^[A-Za-z0-9][A-Za-z0-9.\-]*$/'), JenisSurat::resmi()),
            ]),
            Section::make('Penandatangan bawaan')->columns(2)->schema([
                Select::make('penandatangan_pegawai_id')->label('Pegawai')->searchable()->live()->options(function (Get $get): array {
                    $p = ProfilSurat::untuk(self::unitId($get('penerbit')))['penandatangan'];

                    return Pilihan::pegawai(false) + ($p['pegawai_id'] === null ? [] : [$p['pegawai_id'] => $p['nama']]);
                }),
                TextInput::make('penandatangan_jabatan')->label('Jabatan')->required()->maxLength(150),
                TextInput::make('penandatangan_nama')->label('Nama (bila bukan pegawai)')->maxLength(150)->visible(fn (Get $get): bool => blank($get('penandatangan_pegawai_id'))),
                TextInput::make('penandatangan_nomor')->label('NIY/NIP')->maxLength(50)->visible(fn (Get $get): bool => blank($get('penandatangan_pegawai_id'))),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('simpan')
                ->footer([Actions::make([Action::make('simpan')->label('Simpan')->icon(Heroicon::OutlinedCheck)->submit('simpan')])]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('nomorAwal')->label('Nomor terakhir')->icon(Heroicon::OutlinedHashtag)->color('gray')
                ->modalDescription('Bila tahun ini sudah ada surat bernomor di luar aplikasi, isi nomor urut terakhirnya. Surat berikutnya melanjutkan dari sana.')
                ->schema([
                    Select::make('jenis')->label('Jenis surat')->options(collect(JenisSurat::resmi())->mapWithKeys(fn (JenisSurat $j): array => [$j->value => $j->getLabel()])->all())->required()->live(),
                    TextInput::make('tahun')->label('Tahun')->numeric()->integer()->default(now()->year)->required()->live(onBlur: true),
                    TextInput::make('terakhir')->label('Nomor urut terakhir')->numeric()->integer()->minValue(0)->required()
                        ->helperText(fn (Get $get): string => 'Tercatat sekarang: '.(int) DB::table('surat_counter')->where(['kunci_penerbit' => ProfilSurat::kunci(self::unitId($this->data['penerbit'] ?? null)), 'jenis' => $get('jenis'), 'tahun' => (int) $get('tahun')])->value('terakhir')),
                ])
                ->action(fn (array $data) => Aksi::modal(app(AturNomorAwal::class), [...$data, 'unit_id' => self::unitId($this->data['penerbit'] ?? null)])),
        ];
    }

    /**
     * Pratinjau dari isian yang belum disimpan; logo dari yang sudah tersimpan.
     *
     * @return array<string, mixed>
     */
    private function pratinjau(): array
    {
        $d = $this->data ?? [];
        $p = ProfilSurat::untuk(self::unitId($d['penerbit'] ?? null));
        $kop = ProfilSurat::kop([...$p, ...array_intersect_key(array_map(fn (mixed $v): string => is_string($v) ? $v : '', $d), array_flip(['yayasan', 'lembaga', 'subjudul', 'identitas_izin', 'alamat', 'telepon', 'surel', 'laman']))]);
        $nomor = PenomoranSurat::galatPola((string) ($d['pola_nomor'] ?? '')) ?? PenomoranSurat::format(
            ['kode' => strtoupper((string) ($d['kode_surat_lembaga'] ?? '')), 'pola' => (string) $d['pola_nomor'], 'kode_jenis' => array_map(fn (mixed $k): string => strtoupper((string) $k), $d['kode_jenis'] ?? $p['kode_jenis'])], JenisSurat::Tugas, now(), 1);
        $logo = LogoSurat::dataUri($p['logo']);
        $yayasan = ($d['pakai_logo_yayasan'] ?? false) ? LogoSurat::dataUri($p['logo_yayasan']) : null;

        return ['kop' => $kop, 'nomor' => $nomor, 'kiri' => $yayasan ?? $logo, 'kanan' => $yayasan === null ? null : $logo];
    }

    public function simpan(): void
    {
        $data = $this->form->getState();
        $unggah = $data['logo_unggah'] ?? null;
        $input = [...array_diff_key($data, array_flip(['penerbit', 'logo_unggah'])), 'unit_id' => self::unitId($data['penerbit']), ...($unggah === null ? [] : ['logo_path' => $unggah])];

        if (Aksi::jalankan(app(SimpanProfilSurat::class), $input)->isOk()) {
            Notification::make()->title('Kop dan nomor surat tersimpan')->success()->send();
            $this->isi($data['penerbit']);
        }
    }
}
