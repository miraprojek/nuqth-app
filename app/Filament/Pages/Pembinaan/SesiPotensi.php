<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Potensi\Cetak\CetakPotensiKelas;
use App\Actions\Potensi\Hasil\HitungUlangHasilPotensi;
use App\Actions\Potensi\Hasil\ImporHasilKmLama;
use App\Actions\Potensi\Hasil\InputManualAngketKertas;
use App\Actions\Potensi\Sesi\BuatSesiPotensi;
use App\Actions\Potensi\Sesi\ResetLembarPeserta;
use App\Actions\Potensi\Sesi\UbahStatusSesiPotensi;
use App\Enums\RespondenPotensi;
use App\Enums\Semester;
use App\Enums\StatusSesiPotensi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Kelas;
use App\Models\PotensiButir;
use App\Models\PotensiCetak;
use App\Models\PotensiInstrumen;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Queries\Potensi\RekapPotensi;
use App\Support\Akademik\Periode;
use App\Support\Impor\BerkasKmLama;
use App\Support\Potensi\AksesPotensi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/** Sesi angket potensi: buat/buka/tutup, monitor peserta, rekap & heatmap, kualitas instrumen, input kertas, impor lama (Tahap 12E-1). */
class SesiPotensi extends Page
{
    public const TAB = ['monitor' => 'Monitor', 'rekap' => 'Rekap & heatmap', 'kualitas' => 'Kualitas instrumen'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Analisis Potensi';

    protected static ?string $navigationLabel = 'Sesi & Monitor';

    protected static ?string $title = 'Sesi & Monitor Potensi';

    protected static ?string $slug = 'pembinaan/potensi-sesi';

    protected static ?int $navigationSort = 61;

    protected string $view = 'filament.pages.potensi.sesi';

    #[Url(as: 'sesi')]
    public ?int $sesiId = null;

    #[Url]
    public string $kelas = '';

    #[Url]
    public string $tab = 'monitor';

    /** @var list<array{baris: int, nis: string, status: string, pesan: string}> */
    public array $laporanImpor = [];

    private ?PotensiSesi $dimuat = null;

    public static function canAccess(): bool
    {
        return DasborPotensi::canAccess();
    }

    public function buka(?int $id): void
    {
        $this->sesiId = $id;
        $this->kelas = '';
        $this->laporanImpor = [];
    }

    private function sesi(): ?PotensiSesi
    {
        if ($this->sesiId === null) {
            return null;
        }

        return $this->dimuat ??= AksesPotensi::sesi(Aksi::actor())->with(['instrumen', 'unit', 'tahunAjaran'])->find($this->sesiId);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('buat')->label('Buat sesi')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('potensi.sesi'))
                ->fillForm(function (): array {
                    $unit = array_key_first(Pilihan::unit());

                    return ['unit_id' => $unit, ...$this->bawaanTahun($unit), 'acak_soal' => true, 'tampil_hasil' => true];
                })
                ->schema($this->formSesi())->action(function (array $data): void {
                    $this->buka((int) Aksi::modal(app(BuatSesiPotensi::class), Aksi::polos($data))->data['sesi_id']);
                }),
        ];
    }

    public function ubahAction(): Action
    {
        return Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
            ->visible(fn (): bool => Aksi::bisa('potensi.sesi') && $this->sesi() !== null && $this->sesi()->status !== StatusSesiPotensi::Ditutup)
            ->modalDescription(fn (): ?string => $this->sesi()?->status === StatusSesiPotensi::Aktif ? 'Sesi sudah aktif: hanya nama, waktu selesai, dan tampil hasil yang berubah.' : null)
            ->fillForm(fn (): array => $this->sesi() === null ? [] : [...$this->sesi()->only(['unit_id', 'tahun_ajaran_id', 'instrumen_id', 'nama', 'kelas_ids', 'mulai', 'selesai', 'acak_soal', 'tampil_hasil']), 'semester' => $this->sesi()->semester->value])
            ->schema($this->formSesi())
            ->action(fn (array $data) => $this->selesai(Aksi::modal(app(BuatSesiPotensi::class), ['sesi_id' => $this->sesiId, ...Aksi::polos($data)])));
    }

    public function statusAction(): Action
    {
        $berikut = fn (): ?StatusSesiPotensi => match ($this->sesi()?->status) {
            StatusSesiPotensi::Draft => StatusSesiPotensi::Aktif,
            StatusSesiPotensi::Aktif => StatusSesiPotensi::Ditutup,
            default => null,
        };

        return Action::make('status')->label(fn (): string => $berikut() === StatusSesiPotensi::Aktif ? 'Buka sesi' : 'Tutup sesi')
            ->icon(fn (): Heroicon => $berikut() === StatusSesiPotensi::Aktif ? Heroicon::OutlinedPlay : Heroicon::OutlinedLockClosed)
            ->color(fn (): string => $berikut() === StatusSesiPotensi::Aktif ? 'primary' : 'warning')->requiresConfirmation()
            ->modalDescription(fn (): string => $berikut() === StatusSesiPotensi::Aktif ? 'Peserta bisa mulai mengisi. Kelas dan instrumen tidak bisa diubah lagi.' : 'Peserta tidak bisa mengisi lagi, dan sesi tidak bisa dibuka kembali.')
            ->visible(fn (): bool => Aksi::bisa('potensi.sesi') && $berikut() !== null)
            ->action(fn () => $this->selesai(Aksi::modal(app(UbahStatusSesiPotensi::class), ['sesi_id' => $this->sesiId, 'status' => $berikut()?->value])));
    }

    public function kertasAction(): Action
    {
        return Action::make('kertas')->label('Input kertas')->icon(Heroicon::OutlinedDocumentText)->color('gray')
            ->modalDescription(fn (): string => 'Ketik jawaban berurutan dari nomor 1: '.match ($this->sesi()?->instrumen->skala) {
                'PILIHAN_GANDA' => 'huruf pilihannya (a, b, c, …)',
                'LIKERT_4' => 'angka 1 (Sangat Tidak Sesuai) sampai 4 (Sangat Sesuai)',
                'LIKERT_5' => 'angka 1 (Sangat Tidak Sesuai) sampai 5 (Sangat Sesuai)',
                default => '1 untuk Ya, 0 untuk Tidak',
            }.', titik untuk yang kosong. Spasi diabaikan.')
            ->visible(fn (): bool => Aksi::bisa('potensi.sesi') && $this->sesi() !== null && $this->sesi()->status !== StatusSesiPotensi::Draft)
            ->schema([
                Select::make('santri_id')->label(istilah('santri'))->required()->searchable()->options(fn (): array => $this->sesi()?->peserta()->mapWithKeys(fn (Santri $s): array => [$s->id => "{$s->nis} — {$s->nama}"])->all() ?? []),
                DatePicker::make('tanggal')->label('Tanggal mengisi')->maxDate(today()),
                Textarea::make('jawaban')->label('Jawaban')->required()->rows(4)->extraInputAttributes(['class' => 'nq-kode', 'inputmode' => 'numeric', 'autocomplete' => 'off'])
                    ->live(debounce: 500)->helperText(fn (Get $get): string => count(self::pecahJawaban((string) $get('jawaban'))).' dari '.($this->sesi()?->instrumen->butirPakai()->count() ?? 0).' nomor'),
            ])
            ->action(function (array $data): void {
                $kode = $this->sesi()?->instrumen->butirPakai()->map(fn (PotensiButir $b): string => $b->kode_butir)->all() ?? [];
                $nilai = self::pecahJawaban((string) $data['jawaban']);

                if (count($nilai) !== count($kode)) {
                    throw ValidationException::withMessages(['mountedActions.0.data.jawaban' => 'Jumlah jawaban '.count($nilai).', seharusnya '.count($kode).'.']);
                }

                $this->selesai(Aksi::modal(app(InputManualAngketKertas::class), [
                    'sesi_id' => $this->sesiId, 'santri_id' => $data['santri_id'], 'tanggal' => $data['tanggal'] ?? null,
                    'jawaban' => array_filter(array_combine($kode, $nilai), fn (string $v): bool => $v !== '.'),
                ]));
            });
    }

    public function imporAction(): Action
    {
        return Action::make('impor')->label('Impor hasil lama')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
            ->modalDescription('Baris pertama berisi judul NIS dan JAWABAN (80 karakter 1/0), atau NIS dan KM-001 sampai KM-080. Kolom TANGGAL dan KODE opsional.')
            ->visible(fn (): bool => Aksi::bisa('potensi.sesi') && $this->sesi()?->responden === RespondenPotensi::Santri && $this->sesi()->instrumen->jenis_analisis === 'KM' && $this->sesi()->status !== StatusSesiPotensi::Draft)
            ->schema([
                FileUpload::make('berkas')->label('Berkas (.xlsx atau .csv)')->disk('local')->directory('potensi/impor')->visibility('private')->storeFileNamesIn('nama_asli')->required()->maxSize(5120)
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/plain', 'application/csv']),
                Toggle::make('pertahankan_kode')->label('Pertahankan kode laporan lama (KM-XXXX-XXXX)'),
            ])
            ->action(function (array $data): void {
                $disk = Storage::disk('local');

                try {
                    $baris = BerkasKmLama::baca($disk->path($data['berkas']), (string) $data['nama_asli']);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['mountedActions.0.data.berkas' => $e->getMessage()]);
                } finally {
                    $disk->delete($data['berkas']);
                }

                $r = Aksi::modal(app(ImporHasilKmLama::class), ['sesi_id' => $this->sesiId, 'baris' => $baris, 'pertahankan_kode' => $data['pertahankan_kode'] ?? false]);
                $this->laporanImpor = $r->data['laporan'];
            });
    }

    public function hitungAction(): Action
    {
        return Action::make('hitung')->label('Hitung ulang')->icon(Heroicon::OutlinedArrowPath)->color('gray')->requiresConfirmation()
            ->modalDescription('Skor, narasi, dan QR semua hasil di sesi ini disusun ulang dari jawaban tersimpan memakai instrumen dan teks yang berlaku sekarang.')
            ->visible(fn (): bool => Aksi::bisa('potensi.sesi') && $this->sesi()?->hasil()->exists() === true)
            ->action(fn () => $this->selesai(Aksi::modal(app(HitungUlangHasilPotensi::class), ['sesi_id' => $this->sesiId])));
    }

    public function resetAction(): Action
    {
        return Action::make('reset')->label('Reset')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')->link()->size('sm')
            ->modalHeading('Reset lembar')->modalDescription('Jawaban lama disimpan sebagai arsip, hasilnya ditarik, dan kode QR-nya dicabut. Peserta mengisi dari awal.')
            ->visible(fn (): bool => Aksi::bisa('potensi.sesi'))
            ->schema([TextInput::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(200)])
            ->action(fn (array $data, array $arguments) => $this->selesai(Aksi::modal(app(ResetLembarPeserta::class), ['lembar_id' => (int) ($arguments['lembar'] ?? 0), 'alasan' => $data['alasan']])));
    }

    public function cetakAction(): Action
    {
        return Action::make('cetak')->label('Laporan sekelas')->icon(Heroicon::OutlinedPrinter)->size('sm')
            ->visible(fn (): bool => Aksi::bisa('potensi.cetak'))
            ->action(fn () => Aksi::modal(app(CetakPotensiKelas::class), ['sesi_id' => $this->sesiId, 'kelas_id' => (int) $this->kelas]));
    }

    private function selesai(mixed $hasil): void
    {
        $this->dimuat = null; // layar digambar ulang dari data terbaru
    }

    /** @return list<string> */
    private static function pecahJawaban(string $teks): array
    {
        return mb_str_split(mb_strtolower((string) preg_replace('/\s+/', '', $teks)));
    }

    /** @return array{tahun_ajaran_id: int|null, semester: int} */
    private function bawaanTahun(?int $unitId): array
    {
        $ta = TahunAjaran::query()->where('unit_id', $unitId)->where('is_aktif', true)->first();

        return ['tahun_ajaran_id' => $ta?->id, 'semester' => $ta->semester_aktif->value ?? Semester::Ganjil->value];
    }

    /** @return list<mixed> */
    private function formSesi(): array
    {
        $terkunci = fn (): bool => $this->sesi()?->status === StatusSesiPotensi::Aktif && ($this->mountedActions[0]['name'] ?? '') === 'ubah';

        return [
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required()->live()->disabled($terkunci)->dehydrated()
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    foreach ($this->bawaanTahun((int) $state) as $k => $v) {
                        $set($k, $v);
                    }
                    $set('kelas_ids', []);
                    $set('instrumen_id', null);
                }),
            Select::make('instrumen_id')->label('Instrumen')->options(fn (Get $get): array => PotensiInstrumen::untukUnit((int) $get('unit_id'))->pluck('nama', 'id')->all())->required()->disabled($terkunci)->dehydrated(),
            TextInput::make('nama')->label('Nama sesi')->required()->maxLength(150),
            Select::make('tahun_ajaran_id')->label('Tahun ajaran')->options(fn (Get $get): array => Pilihan::tahunAjaran((int) $get('unit_id')))->required()->live()->disabled($terkunci)->dehydrated(),
            Select::make('semester')->label('Semester')->options(Semester::class)->required()->disabled($terkunci)->dehydrated(),
            Select::make('kelas_ids')->label('Kelas')->multiple()->required()->disabled($terkunci)->dehydrated()->helperText(istilah('santri').' yang ada di dua rombel terpilih tetap dihitung sekali.')
                ->options(fn (Get $get): array => $get('tahun_ajaran_id') === null ? [] : Kelas::query()->with(['unit', 'tahunAjaran'])->whereIn('tahun_ajaran_id', Periode::setara((int) $get('tahun_ajaran_id')))
                    ->orderBy('unit_id')->orderBy('tingkat')->orderBy('nama')->get()->mapWithKeys(fn (Kelas $k): array => [$k->id => $k->labelLengkap()])->all()),
            DateTimePicker::make('mulai')->label('Dibuka')->seconds(false)->disabled($terkunci)->dehydrated(),
            DateTimePicker::make('selesai')->label('Berakhir')->seconds(false),
            Toggle::make('acak_soal')->label('Acak urutan pernyataan')->disabled($terkunci)->dehydrated(),
            Toggle::make('tampil_hasil')->label('Tampilkan hasil di Portal setelah selesai'),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $actor = Aksi::actor();
        $s = $this->sesi();

        if ($s === null) {
            return ['s' => null, 'daftar' => AksesPotensi::sesi($actor)->with(['instrumen', 'unit', 'tahunAjaran'])->withCount('hasil')->latest('id')->limit(100)->get()];
        }

        // Pengelola sesi tanpa hak lihat hasil tetap bisa memantau, tetapi rekap dan skor kosong untuknya.
        $boleh = AksesPotensi::kelasSesi($actor, $s);
        $pilihan = RekapPotensi::pilihanKelas($s, $boleh);
        $kelas = isset($pilihan[(int) $this->kelas]) ? [(int) $this->kelas] : $boleh;
        $tab = isset(self::TAB[$this->tab]) ? $this->tab : 'monitor';

        // Skor penalaran hanya untuk BK, psikolog, dan pimpinan (§B8); pengelola sesi tetap bisa memantau pesertanya.
        $lihat = $s->instrumen->jenis_analisis !== 'PENALARAN' || AksesPotensi::bolehPenalaran($actor);

        return [
            's' => $s, 'lihat' => $lihat, 'pilihanKelas' => $pilihan, 'satu' => count($kelas) === 1 ? $kelas[0] : null, 'tabAktif' => $tab,
            'monitor' => $tab === 'monitor' ? RekapPotensi::monitor($s, $kelas) : [],
            'rekap' => $lihat && $tab === 'rekap' ? RekapPotensi::sesi($s, $kelas) : null,
            'kualitas' => $lihat && $tab === 'kualitas' ? RekapPotensi::kualitas($s, $kelas) : null,
            'cetakan' => count($kelas) === 1 && Aksi::bisa('potensi.cetak') ? PotensiCetak::query()->withoutGlobalScope('unit')->where('sesi_id', $s->id)->where('kelas_id', $kelas[0])->latest('id')->limit(3)->get() : collect(),
        ];
    }
}
