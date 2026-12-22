<?php

namespace App\Filament\Pages;

use App\Actions\Akademik\Rapor\AturPengaturanRapor;
use App\Actions\Akademik\Rapor\CetakRaporKelas;
use App\Actions\Akademik\Rapor\FinalkanRapor;
use App\Actions\Akademik\Rapor\SimpanCatatanRapor;
use App\Actions\Akademik\Rapor\TerbitkanRapor;
use App\Actions\Rapor\AturPengaturanKhs;
use App\Actions\Rapor\TerbitkanAsts;
use App\Enums\BahasaPengantar;
use App\Enums\Jenjang;
use App\Enums\PredikatSikap;
use App\Enums\Semester;
use App\Enums\StatusCetak;
use App\Enums\StatusRapor;
use App\Enums\TemplateRapor;
use App\Enums\TipeRombel;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Kelas;
use App\Models\KomponenNilai;
use App\Models\MapelKelas;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\RaporCetak;
use App\Queries\Akademik\DataRapor;
use App\Queries\Rapor\DataRaporPondok;
use App\Support\Akademik\AksesNilai;
use App\Support\Akademik\HitungKhs;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Rapor per kelas (SPEC §6.3): catatan wali kelas & sikap → finalkan (snapshot) → terbitkan (bernomor)
 * → cetak PDF 1 kelas lewat antrean. Legger PDF/Excel & pengaturan template rapor per unit.
 */
class RaporKelas extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Rapor & Legger';

    protected static ?string $title = 'Rapor & Legger';

    protected static ?string $slug = 'rapor-kelas';

    protected static ?int $navigationSort = 25;

    protected string $view = 'filament.pages.akademik.rapor-kelas';

    #[Url(as: 'kelas')]
    public ?int $kelasId = null;

    #[Url(as: 'smt')]
    public ?int $semester = null;

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return $u !== null && ($u->can('rapor.view') || $u->can('rapor.wali_kelas') || $u->can('rapor.terbitkan'));
    }

    public function mount(): void
    {
        $this->kelasId ??= array_key_first(self::pilihanKelas());
        $this->semester ??= $this->kelas()?->tahunAjaran?->semester_aktif->value ?? Semester::Ganjil->value;
    }

    /** @return array<int, string> */
    public static function pilihanKelas(): array
    {
        $ids = AksesNilai::kelasRaporIds(Aksi::actor());
        $q = Kelas::query()->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true))->orderBy('tingkat')->orderBy('nama');

        if ($ids !== null) {
            $q->whereIn('id', $ids === [] ? [0] : $ids);
        }

        return $q->pluck('nama', 'id')->all();
    }

    private function kelas(): ?Kelas
    {
        if ($this->kelasId === null) {
            return null;
        }

        $kelas = Kelas::query()->with(['tahunAjaran', 'unit'])->find($this->kelasId);

        return $kelas !== null && AksesNilai::bolehKelas(Aksi::actor(), $kelas) ? $kelas : null;
    }

    private function smt(): Semester
    {
        return Semester::tryFrom((int) $this->semester) ?? Semester::Ganjil;
    }

    /** @return array<string, mixed> */
    private function dasar(): array
    {
        return ['kelas_id' => $this->kelasId, 'semester' => $this->semester];
    }

    protected function getHeaderActions(): array
    {
        $boleh = fn (string $izin): bool => auth()->user()?->can($izin) ?? false;

        return [
            Action::make('finalkan')
                ->label('Finalkan rapor')
                ->icon(Heroicon::OutlinedLockClosed)
                ->visible(fn (): bool => $this->kelas() !== null && $boleh('rapor.wali_kelas'))
                ->requiresConfirmation()
                ->modalDescription('Semua nilai mapel harus sudah final. Isi rapor dibekukan (snapshot) sehingga perubahan data berikutnya tidak mengubah rapor.')
                ->action(fn () => Aksi::jalankanAtauBeritahu(app(FinalkanRapor::class), $this->dasar())),
            Action::make('terbitkan')
                ->label('Terbitkan')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->visible(fn (): bool => $this->kelas() !== null && $boleh('rapor.terbitkan'))
                ->requiresConfirmation()
                ->modalDescription('Rapor final diberi nomor resmi dan terkunci permanen. Nilai tidak bisa dibuka kembali setelah terbit.')
                ->action(fn () => Aksi::jalankanAtauBeritahu(app(TerbitkanRapor::class), $this->dasar())),
            Action::make('cetak')
                ->label('Cetak PDF kelas')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn (): bool => $this->kelas() !== null && $boleh('rapor.cetak'))
                ->action(fn () => Aksi::jalankanAtauBeritahu(app(CetakRaporKelas::class), $this->dasar(), 'Cetak rapor masuk antrean.')),
            ActionGroup::make([
                Action::make('leggerPdf')->label('Legger PDF')->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->url(fn (): string => route('filament.admin.akademik.legger', ['kelas' => $this->kelasId, 'semester' => $this->semester, 'format' => 'pdf']), shouldOpenInNewTab: true),
                Action::make('leggerXlsx')->label('Legger Excel')->icon(Heroicon::OutlinedTableCells)
                    ->url(fn (): string => route('filament.admin.akademik.legger', ['kelas' => $this->kelasId, 'semester' => $this->semester, 'format' => 'xlsx'])),
                Action::make('pratinjau')->label('Pratinjau rapor (PDF)')->icon(Heroicon::OutlinedEye)
                    ->url(fn (): string => route('filament.admin.akademik.rapor', ['kelas' => $this->kelasId, 'semester' => $this->semester]), shouldOpenInNewTab: true),
            ])->label('Unduh')->icon(Heroicon::OutlinedArrowDownTray)->button()->color('gray')
                ->visible(fn (): bool => $this->kelas() !== null && $boleh('rapor.cetak')),
            $this->dokumenAction(),
            $this->pengaturanAction(),
            $this->khsAction(),
        ];
    }

    private function pondok(): bool
    {
        return $this->kelas()?->tipe_rombel === TipeRombel::PondokTmi;
    }

    /** Dokumen Tahap 12D-1 ber-QR: Buku Rapor Pondok (ID/AR/EN) / Rapor Kurikulum Merdeka, ASTS & KHS, analitik. */
    private function dokumenAction(): ActionGroup
    {
        $url = fn (?string $bagian = null): string => route('filament.admin.akademik.rapor-dokumen', array_filter(['kelas' => $this->kelasId, 'semester' => $this->semester, 'bagian' => $bagian]));
        $boleh = fn (string $izin): bool => auth()->user()?->can($izin) ?? false;

        return ActionGroup::make([
            Action::make('bukuRapor')->label(fn (): string => $this->pondok() ? 'Buku Rapor Pondok (ID·AR·EN)' : 'Rapor Kurikulum Merdeka')->icon(Heroicon::OutlinedBookOpen)
                ->url(fn (): string => $url(), shouldOpenInNewTab: true),
            Action::make('asts')->label('Laporan ASTS')->icon(Heroicon::OutlinedDocumentChartBar)->visible(fn (): bool => $this->pondok())
                ->url(fn (): string => $url('asts'), shouldOpenInNewTab: true),
            Action::make('khsPdf')->label('KHS berbobot')->icon(Heroicon::OutlinedCalculator)->visible(fn (): bool => $this->pondok())
                ->url(fn (): string => $url('khs'), shouldOpenInNewTab: true),
            Action::make('terbitkanAsts')->label('Terbitkan ASTS ke portal')->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (): bool => $this->pondok() && $boleh('rapor.asts_terbitkan'))
                ->requiresConfirmation()->modalDescription('Laporan ASTS rombel ini bisa diunduh wali & santri di portal. Rapor yang sudah terbit tidak diubah.')
                ->action(fn () => Aksi::jalankanAtauBeritahu(app(TerbitkanAsts::class), $this->dasar())),
            Action::make('analitik')->label('Analitik & profil rombel')->icon(Heroicon::OutlinedPresentationChartLine)->visible(fn (): bool => $boleh('analitik.view'))
                ->url(fn (): string => AnalitikHasilBelajar::getUrl(['jalur' => $this->kelas()?->tipe_rombel->value, 'kelas' => $this->kelasId, 'smt' => $this->semester])),
        ])->label('Dokumen ber-QR')->icon(Heroicon::OutlinedQrCode)->button()->color('gray')
            ->extraAttributes(['data-nq-tur' => 'rapor-dokumen'])
            ->visible(fn (): bool => $this->kelas() !== null && $boleh('rapor.cetak'));
    }

    private function pengaturanAction(): Action
    {
        return Action::make('pengaturan')
            ->label('Pengaturan rapor')
            ->icon(Heroicon::OutlinedCog6Tooth)
            ->color('gray')
            ->visible(fn (): bool => $this->kelas() !== null && (auth()->user()?->can('komponen_nilai.kelola') ?? false))
            ->modalWidth('3xl')
            ->fillForm(function (): array {
                $p = PengaturanRapor::untukUnit((int) $this->kelas()?->unit_id);

                return [
                    'template' => $p->template->value,
                    'bahasa' => $p->bahasa->value,
                    'judul' => $p->judul,
                    'judul_arab' => $p->judul_arab,
                    'jabatan_kepala' => $p->jabatan_kepala,
                    'tanggal_rapor' => $p->tanggal_rapor?->toDateString(),
                    'angka_arab' => (bool) $p->angka_arab,
                    'tampilkan_peringkat' => (bool) $p->tampilkan_peringkat,
                    'predikat' => $p->predikat,
                ];
            })
            ->schema([
                Grid::make(2)->schema([
                    Select::make('template')->label('Template')->options(TemplateRapor::class)->required()
                        ->helperText('Diniyah: tata letak Arab kanan-ke-kiri (rapor diniyah/TMI).'),
                    Select::make('bahasa')->label('Bahasa rapor')->options(BahasaPengantar::class)->required(),
                    TextInput::make('judul')->label('Judul rapor')->maxLength(120),
                    TextInput::make('judul_arab')->label('Judul Arab')->maxLength(120)->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar', 'class' => 'nq-arab-besar']),
                    TextInput::make('jabatan_kepala')->label('Jabatan penandatangan')->maxLength(60),
                    DatePicker::make('tanggal_rapor')->label('Tanggal rapor'),
                    Toggle::make('angka_arab')->label('Angka Arab-Indik (٠١٢٣) di rapor diniyah'),
                    Toggle::make('tampilkan_peringkat')->label('Tampilkan peringkat kelas'),
                ]),
                Repeater::make('predikat')->label('Predikat nilai (batas bawah)')
                    ->schema([
                        TextInput::make('min')->label('Min')->numeric()->minValue(0)->maxValue(100)->required(),
                        TextInput::make('kode')->label('Kode')->maxLength(5)->required(),
                        TextInput::make('label')->label('Label')->maxLength(40)->required(),
                        TextInput::make('label_arab')->label('Label Arab')->maxLength(40)->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar']),
                    ])->columns(4)->minItems(2)->maxItems(10)->reorderable(false),
            ])
            ->action(function (array $data): void {
                Aksi::jalankanAtauBeritahu(app(AturPengaturanRapor::class), [...Aksi::polos($data), 'unit_id' => $this->kelas()?->unit_id,
                    'angka_arab' => (bool) ($data['angka_arab'] ?? false), 'tampilkan_peringkat' => (bool) ($data['tampilkan_peringkat'] ?? false),
                    'predikat' => array_values($data['predikat'] ?? [])]);
            });
    }

    /** Bobot & pemetaan KHS rombel pondok + ambang EWS (Tahap 12D-1, D-166/D-168). */
    private function khsAction(): Action
    {
        $kolom = fn (string $k): Select => Select::make("khs_pemetaan.{$k}")->label('Komponen '.HitungKhs::SINGKAT[$k])->multiple()
            ->options(fn (): array => KomponenNilai::query()->where('unit_id', $this->kelas()?->unit_id)->where('is_aktif', true)->orderBy('urutan')->pluck('nama', 'kode')->all());

        return Action::make('khs')
            ->label('Bobot KHS & EWS')
            ->icon(Heroicon::OutlinedCalculator)
            ->color('gray')
            ->visible(fn (): bool => $this->kelas() !== null && (auth()->user()?->can('komponen_nilai.kelola') ?? false))
            ->modalWidth('3xl')
            ->modalDescription('Rombel Pondok TMI: Nilai Akhir KHS = PH×b1 + NK×b2 + ASTS×b3 + ASAS×b4 dan menjadi angka rapor. NK kosong = otomatis dari absensi harian (alpa mengurangi).')
            ->fillForm(function (): array {
                $p = PengaturanRapor::untukUnit((int) $this->kelas()?->unit_id);

                return ['khs_bobot' => $p->khsBobot(), 'khs_pemetaan' => $p->khsPemetaan(), 'ews_aturan' => $p->ewsAturan(), 'nama_inggris_lembaga' => $p->nama_inggris_lembaga];
            })
            ->schema([
                Grid::make(4)->schema(array_map(fn (string $k): TextInput => TextInput::make("khs_bobot.{$k}")->label('Bobot '.HitungKhs::SINGKAT[$k].' (%)')
                    ->numeric()->integer()->minValue(0)->maxValue(100)->required(), HitungKhs::KOLOM)),
                Grid::make(2)->schema(array_map($kolom, HitungKhs::KOLOM)),
                Grid::make(3)->schema([
                    TextInput::make('ews_aturan.turun')->label('EWS: turun ≥ (poin)')->numeric()->integer()->minValue(1)->maxValue(50)->required(),
                    TextInput::make('ews_aturan.mapel_bawah')->label('EWS: mapel < KKM ≥')->numeric()->integer()->minValue(1)->maxValue(30)->required(),
                    TextInput::make('ews_aturan.alpa')->label('EWS: alpa ≥ (hari)')->numeric()->integer()->minValue(1)->maxValue(60)->required(),
                ]),
                TextInput::make('nama_inggris_lembaga')->label('Nama lembaga (Inggris)')->maxLength(150),
            ])
            ->action(function (array $data): void {
                $pemetaan = array_map(fn ($v): array => array_values((array) $v), array_replace(array_fill_keys(HitungKhs::KOLOM, []), $data['khs_pemetaan'] ?? []));
                Aksi::jalankanAtauBeritahu(app(AturPengaturanKhs::class), [...$data, 'khs_pemetaan' => $pemetaan, 'unit_id' => $this->kelas()?->unit_id]);
            });
    }

    public function catatanAction(): Action
    {
        return Action::make('catatan')
            ->label('Catatan')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->link()
            ->modalHeading(fn (array $arguments): string => 'Catatan rapor — '.($arguments['nama'] ?? ''))
            ->fillForm(function (array $arguments): array {
                $r = Rapor::query()->where('kelas_id', $this->kelasId)->where('semester', $this->semester)->where('santri_id', (int) ($arguments['santri'] ?? 0))->first();

                return ['predikat_sikap' => $r?->predikat_sikap?->value, 'sikap' => $r?->sikap, 'catatan_wali_kelas' => $r?->catatan_wali_kelas,
                    'kepribadian' => $r->kepribadian ?? [], 'catatan_bahasa' => $r->catatan_bahasa ?? [], 'capaian' => $r->capaian ?? [],
                    'kokurikuler' => $r->kokurikuler ?? [], 'pkl' => $r->pkl ?? []];
            })
            ->schema([
                Select::make('predikat_sikap')->label('Predikat sikap')->options(PredikatSikap::class),
                Textarea::make('sikap')->label('Deskripsi sikap')->rows(2)->maxLength(500),
                Textarea::make('catatan_wali_kelas')->label('Catatan wali kelas')->rows(4)->maxLength(1000),
                // Buku Rapor Pondok TMI: kepribadian A–E & catatan Arab/Inggris.
                Grid::make(4)->visible(fn (): bool => $this->pondok())->schema(array_map(fn (string $k, array $l): Select => Select::make("kepribadian.{$k}")->label($l['id'])
                    ->options(array_combine(['A', 'B', 'C', 'D', 'E'], ['A', 'B', 'C', 'D', 'E'])), array_keys(DataRaporPondok::KEPRIBADIAN), DataRaporPondok::KEPRIBADIAN)),
                Textarea::make('catatan_bahasa.ar')->label('Catatan (Arab)')->rows(3)->maxLength(1000)->visible(fn (): bool => $this->pondok())
                    ->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar', 'class' => 'nq-arab-besar']),
                Textarea::make('catatan_bahasa.en')->label('Catatan (Inggris)')->rows(3)->maxLength(1000)->visible(fn (): bool => $this->pondok()),
                // Rapor Kurikulum Merdeka: capaian kompetensi per mapel, kokurikuler & PKL (SMK).
                Grid::make(1)->visible(fn (): bool => ! $this->pondok())->schema(fn (): array => MapelKelas::query()->where('kelas_id', $this->kelasId)->with('mapel')->get()
                    ->map(fn (MapelKelas $mk): Textarea => Textarea::make('capaian.'.$mk->mapel_id)->label('Capaian — '.$mk->mapel->nama)->rows(2)->maxLength(600)
                        ->placeholder('Kosong = dari deskripsi nilai / kalimat otomatis'))->all()),
                Repeater::make('kokurikuler')->label('Kokurikuler')->visible(fn (): bool => ! $this->pondok())->maxItems(10)->defaultItems(0)
                    ->schema([TextInput::make('judul')->label('Judul')->required()->maxLength(150), TextInput::make('tema')->label('Tema')->maxLength(100),
                        Textarea::make('deskripsi')->label('Deskripsi')->rows(2)->maxLength(600)])->columns(2),
                Repeater::make('pkl')->label('Praktik Kerja Lapangan')->maxItems(10)->defaultItems(0)
                    ->visible(fn (): bool => ! $this->pondok() && $this->kelas()?->unit?->jenjang === Jenjang::Smk)
                    ->schema([TextInput::make('mitra')->label('Mitra DU/DI')->required()->maxLength(150), TextInput::make('lokasi')->label('Lokasi')->maxLength(200),
                        TextInput::make('bulan')->label('Lamanya (bulan)')->numeric()->integer()->minValue(0)->maxValue(24), Textarea::make('keterangan')->label('Keterangan')->rows(2)->maxLength(600)])->columns(2),
            ])
            ->action(function (array $data, array $arguments): void {
                Aksi::jalankanAtauBeritahu(app(SimpanCatatanRapor::class), [
                    ...$this->dasar(),
                    'santri_id' => (int) ($arguments['santri'] ?? 0),
                    'predikat_sikap' => $data['predikat_sikap'] instanceof BackedEnum ? $data['predikat_sikap']->value : ($data['predikat_sikap'] ?: null),
                    'sikap' => $data['sikap'] ?: null,
                    'catatan_wali_kelas' => $data['catatan_wali_kelas'] ?: null,
                    ...array_intersect_key($data, array_flip($this->pondok() ? ['kepribadian', 'catatan_bahasa'] : ['capaian', 'kokurikuler', 'pkl'])),
                ]);
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $kelas = $this->kelas();
        $rekap = $kelas === null ? null : app(DataRapor::class)->kelas($kelas, $this->smt());
        $rapor = $kelas === null ? collect() : Rapor::query()->where('kelas_id', $kelas->id)->where('semester', $this->semester)->get()->keyBy('santri_id');
        $cetak = $kelas === null ? null : RaporCetak::query()->where('kelas_id', $kelas->id)->where('semester', $this->semester)->latest('id')->first();

        return [
            'pilihanKelas' => self::pilihanKelas(),
            'semesterPilihan' => collect(Semester::cases())->mapWithKeys(fn (Semester $s): array => [$s->value => $s->getLabel()])->all(),
            'rekap' => $rekap,
            'adaUmum' => $rekap !== null && array_filter(array_column($rekap['santri'], 'umum')) !== [],
            'rapor' => $rapor,
            'cetak' => $cetak,
            'sedangCetak' => $cetak !== null && in_array($cetak->status, [StatusCetak::Antre, StatusCetak::Proses], true),
            'bolehCatatan' => (auth()->user()?->can('rapor.wali_kelas') ?? false),
            'statusRapor' => fn (?Rapor $r): StatusRapor => $r === null ? StatusRapor::Draft : $r->status,
        ];
    }
}
