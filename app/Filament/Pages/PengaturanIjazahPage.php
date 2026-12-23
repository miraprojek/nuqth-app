<?php

namespace App\Filament\Pages;

use App\Actions\Ijazah\SimpanKomponenUjianPraktik;
use App\Actions\Ijazah\SimpanPengaturanIjazah;
use App\Enums\ModeNihai;
use App\Enums\SyaratIjazah;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\KomponenUjianPraktik;
use App\Models\PengaturanIjazah;
use App\Queries\Ijazah\DataIjazah;
use App\Support\Ijazah\OrnamenIjazah;
use App\Support\Ijazah\RedaksiIjazah;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Ornamen, redaksi, nomor, bobot nilai, dan syarat bebas tanggungan per unit (Tahap 12D-2).
 *
 * @property-read Schema $form
 */
class PengaturanIjazahPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationParentItem = 'Pengajuan Ijazah';

    protected static ?string $navigationLabel = 'Pengaturan Ijazah';

    protected static ?string $title = 'Pengaturan Ijazah & Transkrip';

    protected static ?string $slug = 'pengaturan-ijazah';

    protected static ?int $navigationSort = 31;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ijazah.pengaturan') ?? false;
    }

    public function mount(): void
    {
        $this->isi(array_key_first(Pilihan::unit()));
    }

    private function isi(?int $unitId): void
    {
        $p = $unitId === null ? new PengaturanIjazah : PengaturanIjazah::untukUnit($unitId);
        $this->form->fill([...$p->only(PengaturanIjazah::KOLOM), 'unit_id' => $unitId, 'syarat' => $p->syarat ?? [], 'ornamen_unggah' => null,
            'komponen' => $unitId === null ? [] : KomponenUjianPraktik::query()->where('unit_id', $unitId)->orderBy('urutan')->orderBy('id')->get(['id', ...KomponenUjianPraktik::KOLOM])->toArray()]);
    }

    public function form(Schema $schema): Schema
    {
        $arab = ['dir' => 'rtl', 'lang' => 'ar', 'class' => 'nq-arab'];

        return $schema->statePath('data')->components([
            Section::make('Unit & nilai')->columns(3)->schema([
                Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required()->live()
                    ->afterStateUpdated(fn (mixed $state) => $this->isi(is_numeric($state) ? (int) $state : null)),
                TextInput::make('bobot_rapor')->label('Bobot rata-rata rapor')->numeric()->minValue(0)->maxValue(100)->suffix('%')->required()
                    ->helperText('Sisanya bobot Nilai Ujian Sekolah. Dipakai transkrip jalur Formal.'),
                Select::make('skala_hasil')->label('Skala nilai di ijazah')->options([10 => '0–10 (mis. 8,6)', 100 => '0–100 (mis. 86)'])->required()->selectablePlaceholder(false),
            ]),
            Section::make("Ujian Niha'i (Pondok, kelas akhir)")->columns(2)->schema([
                Select::make('mode_nihai')->label("Nilai Niha'i di transkrip")->options(ModeNihai::class)->required()->selectablePlaceholder(false)->live(),
                TextInput::make('bobot_rapor_nihai')->label('Bobot rata-rata rapor')->numeric()->integer()->minValue(0)->maxValue(100)->suffix('%')->required()
                    ->helperText("Sisanya bobot Niha'i; 0 = nilai akhir 100% Niha'i. Hanya dipakai pada mode kolom terpisah."),
                Toggle::make('wajib_nihai')->label("Niha'i wajib tuntas sebelum ijazah")->helperText('Semua mapel yang diujikan di rombel akhir harus bernilai dan mencapai KKM.'),
                Toggle::make('wajib_praktik')->label('Ujian praktik wajib tuntas sebelum ijazah')->helperText('Berlaku untuk komponen aktif bertanda wajib lulus.'),
            ]),
            Section::make('Komponen ujian praktik')->description('Seret untuk mengubah urutan. Komponen tidak dihapus; matikan "Aktif" bila tidak dipakai lagi.')->schema([
                Repeater::make('komponen')->hiddenLabel()->addActionLabel('Tambah komponen')->deletable(false)->defaultItems(0)->maxItems(30)->columns(4)
                    ->itemLabel(fn (array $state): ?string => $state['nama_id'] ?? null)
                    ->schema([
                        Hidden::make('id'),
                        TextInput::make('kode')->label('Kode')->required()->maxLength(20)->regex('/^[A-Za-z0-9_-]+$/'),
                        TextInput::make('nama_id')->label('Nama (Indonesia)')->required()->maxLength(100),
                        TextInput::make('nama_ar')->label('Nama (Arab)')->maxLength(100)->extraInputAttributes($arab),
                        TextInput::make('nama_en')->label('Nama (Inggris)')->maxLength(100),
                        TextInput::make('kkm')->label('KKM')->numeric()->integer()->minValue(0)->maxValue(100)->default(70)->required(),
                        Toggle::make('aktif')->label('Aktif')->default(true)->inline(false),
                        Toggle::make('wajib_lulus')->label('Wajib lulus')->default(true)->inline(false),
                        Toggle::make('masuk_kumulatif')->label('Masuk rata-rata & IPK')->default(true)->inline(false),
                    ]),
            ]),
            Section::make('Ornamen ijazah pondok')
                ->description(fn (): string => OrnamenIjazah::resmi(PengaturanIjazah::untukUnit((int) ($this->data['unit_id'] ?? 0)))
                    ? 'Ornamen lembaga sudah terpasang. Unggah lagi untuk menggantinya; ijazah yang sudah terbit ikut memakai ornamen baru saat dicetak ulang.'
                    : 'Masih memakai ornamen contoh. Ijazah resmi belum bisa diterbitkan sampai ornamen lembaga diunggah.')
                ->schema([
                    FileUpload::make('ornamen_unggah')->label('Berkas ornamen (A4 potret, JPG/PNG)')->disk('local')->directory(OrnamenIjazah::UNGGAHAN)->visibility('private')
                        ->acceptedFileTypes(['image/jpeg', 'image/png'])->maxSize(15360)->helperText('Minimal 1654 × 2339 piksel. Kosongkan area tengah: 24–188 mm dari kiri dan 19–276 mm dari atas.'),
                ]),
            Section::make('Teks & nomor')->columns(2)->schema([
                TextInput::make('nomor_sk')->label('Nomor SK')->maxLength(150)->placeholder('04/SKL-01/PPDN/VI/2026'),
                TextInput::make('kode_serial')->label('Kode Serial No')->maxLength(40)->regex('/^[A-Za-z0-9.\/-]+$/')->placeholder('PPDN/04/RG')->helperText('Dilanjutkan otomatis dengan tahun, bulan, dan urutan, mis. /2606001.'),
                TextInput::make('nspp')->label('NSPP')->maxLength(30),
                TextInput::make('nama_latin')->label('Nama program (Latin)')->maxLength(150)->placeholder(RedaksiIjazah::PROGRAM_LATIN),
                TextInput::make('nama_arab')->label('Nama pondok (Arab)')->maxLength(150)->extraInputAttributes($arab)->helperText('Kosong = memakai nama Arab di Pengaturan Pondok.'),
                TextInput::make('kota_arab')->label('Kota penerbitan (Arab)')->maxLength(80)->extraInputAttributes($arab)->placeholder('بونوروغو'),
                TextInput::make('lokasi_arab')->label('Alamat singkat (Arab, opsional)')->maxLength(150)->extraInputAttributes($arab),
                TextInput::make('redaksi_mengajar')->label('Hak mengajar (Arab)')->maxLength(120)->extraInputAttributes($arab)->placeholder(RedaksiIjazah::HAK_MENGAJAR),
                TextInput::make('direktur_nama')->label('Nama pimpinan pondok (مدير المعهد)')->maxLength(150)->extraInputAttributes(['dir' => 'auto']),
                TextInput::make('kepala_nama')->label('Nama kepala madrasah (مدير المدرسة)')->maxLength(150)->extraInputAttributes(['dir' => 'auto']),
            ]),
            Section::make('Syarat bebas tanggungan')->description('Bebas tunggakan, kelulusan, dan data diri selalu diperiksa. Pilih syarat tambahan bila diperlukan.')->schema([
                CheckboxList::make('syarat')->hiddenLabel()->columns(2)
                    ->options(collect(SyaratIjazah::cases())->reject(fn (SyaratIjazah $s): bool => in_array($s, SyaratIjazah::WAJIB, true))->mapWithKeys(fn (SyaratIjazah $s): array => [$s->value => $s->getLabel()])->all()),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('simpan')
                ->footer([Actions::make([
                    Action::make('simpan')->label('Simpan')->icon(Heroicon::OutlinedCheck)->submit('simpan'),
                    Action::make('pratinjauL')->label('Pratinjau putra')->icon(Heroicon::OutlinedEye)->color('gray')->url(fn (): ?string => $this->urlContoh('L'), shouldOpenInNewTab: true),
                    Action::make('pratinjauP')->label('Pratinjau putri')->icon(Heroicon::OutlinedEye)->color('gray')->url(fn (): ?string => $this->urlContoh('P'), shouldOpenInNewTab: true),
                ])]),
        ]);
    }

    public function getSubheading(): ?string
    {
        $kurang = DataIjazah::kurangLembaga(PengaturanIjazah::untukUnit((int) ($this->data['unit_id'] ?? 0)));

        return $kurang === [] ? 'Lengkap. Ijazah pondok unit ini sudah bisa diterbitkan.' : 'Untuk menerbitkan ijazah pondok, lengkapi: '.implode(', ', $kurang).'.';
    }

    private function urlContoh(string $jk): ?string
    {
        $unit = $this->data['unit_id'] ?? null;

        return is_numeric($unit) ? route('filament.admin.ijazah.contoh', ['unit' => (int) $unit, 'jk' => $jk]) : null;
    }

    public function simpan(): void
    {
        $data = $this->form->getState();
        // Baris dicocokkan lewat `id`; urutan mengikuti posisi di layar.
        $komponen = array_map(fn (array $k, int $i): array => [...$k, 'urutan' => $i + 1], $k = array_values($data['komponen'] ?? []), array_keys($k));
        unset($data['komponen']);

        DB::transaction(function () use ($data, $komponen): void {
            Aksi::jalankan(app(SimpanPengaturanIjazah::class), $data);
            Aksi::jalankan(app(SimpanKomponenUjianPraktik::class), ['unit_id' => $data['unit_id'], 'komponen' => $komponen]);
        });
        Notification::make()->title('Pengaturan ijazah tersimpan')->success()->send();
        $this->isi((int) $data['unit_id']);
    }
}
