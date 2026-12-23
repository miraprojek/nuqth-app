<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Potensi\Master\SalinInstrumenUnit;
use App\Actions\Potensi\Master\SimpanInstrumen;
use App\Actions\Potensi\Master\SimpanTeksPotensi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\PotensiButir;
use App\Models\PotensiDimensi;
use App\Models\PotensiInstrumen;
use App\Models\PotensiTeks;
use App\Support\AksesUnit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Master instrumen dan teks potensi (Tahap 12E-1). Bawaan hanya bisa diubah pemilik akses semua unit; unit lain bekerja di salinannya.
 * Kode dimensi butir tidak pernah bisa diubah di sini karena menentukan paritas skor (§A4).
 */
class InstrumenPotensi extends Page
{
    public const KATEGORI = ['template_narasi' => 'Template narasi', 'arketipe' => 'Arketipe pasangan', 'flag' => 'Catatan kualitas', 'konsep' => 'Lampiran konsep', 'saran_umum' => 'Saran umum', 'pertimbangan_karir' => 'Pertimbangan karier'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Analisis Potensi';

    protected static ?string $navigationLabel = 'Instrumen & Teks';

    protected static ?string $title = 'Instrumen & Teks Potensi';

    protected static ?string $slug = 'pembinaan/potensi-instrumen';

    protected static ?int $navigationSort = 64;

    protected string $view = 'filament.pages.potensi.instrumen';

    #[Url(as: 'instrumen')]
    public ?int $instrumenId = null;

    #[Url]
    public string $teks = '';

    #[Url]
    public string $unit = '';

    public static function canAccess(): bool
    {
        return Aksi::bisa('potensi.kelola');
    }

    public function mount(): void
    {
        $this->unit = isset(Pilihan::unit()[(int) $this->unit]) ? $this->unit : (string) array_key_first(Pilihan::unit());
    }

    private function instrumen(): ?PotensiInstrumen
    {
        return $this->instrumenId === null ? null : PotensiInstrumen::query()->with(['dimensi', 'butir', 'kategori', 'unit'])->find($this->instrumenId);
    }

    /** Bawaan (tanpa unit) hanya untuk pemegang akses semua unit; Action memeriksa hal yang sama. */
    private static function bolehUbah(?int $unitId): bool
    {
        return AksesUnit::boleh(Aksi::actor(), $unitId);
    }

    public function salinAction(): Action
    {
        return Action::make('salin')->label('Salin untuk unit')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')
            ->modalDescription('Unit mendapat salinan sendiri yang bisa disunting. Sesi baru di unit itu memakai salinannya.')
            ->visible(fn (): bool => $this->instrumen()?->unit_id === null && $this->instrumenId !== null)
            ->schema([Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required()])
            ->action(function (array $data): void {
                $this->instrumenId = (int) Aksi::modal(app(SalinInstrumenUnit::class), ['instrumen_id' => $this->instrumenId, 'unit_id' => $data['unit_id']])->data['instrumen_id'];
            });
    }

    public function pengaturanAction(): Action
    {
        return Action::make('pengaturan')->label('Pengaturan')->icon(Heroicon::OutlinedCog6Tooth)
            ->visible(fn (): bool => $this->instrumen() !== null && self::bolehUbah($this->instrumen()->unit_id))
            ->fillForm(fn (): array => $this->instrumen()?->only(['nama', 'petunjuk', 'disclaimer', 'ambang_dominan', 'min_detik_wajar', 'fallback_maks', 'acak_soal', 'aktif']) ?? [])
            ->schema([
                TextInput::make('nama')->label('Nama')->required()->maxLength(200),
                Textarea::make('petunjuk')->label('Petunjuk')->rows(3)->maxLength(3000),
                Textarea::make('disclaimer')->label('Catatan penafsiran')->rows(3)->required()->maxLength(2000),
                TextInput::make('ambang_dominan')->label('Ambang dominan (persen)')->numeric()->minValue(1)->maxValue(100),
                TextInput::make('min_detik_wajar')->label('Durasi minimal wajar (detik)')->integer()->minValue(0)->maxValue(7200),
                Toggle::make('fallback_maks')->label('Pakai yang tertinggi bila tidak ada yang mencapai ambang'),
                Toggle::make('acak_soal')->label('Acak urutan pernyataan'),
                Toggle::make('aktif')->label('Aktif'),
            ])
            ->action(fn (array $data) => Aksi::modal(app(SimpanInstrumen::class), ['instrumen_id' => $this->instrumenId, ...$data]));
    }

    public function butirAction(): Action
    {
        return Action::make('butir')->label('Ubah teks')->size('sm')->color('gray')
            ->visible(fn (): bool => $this->instrumen() !== null && self::bolehUbah($this->instrumen()->unit_id))
            ->modalHeading(fn (array $arguments): string => 'Ubah teks '.(PotensiButir::query()->where('instrumen_id', $this->instrumenId)->find($arguments['id'] ?? 0)->kode_butir ?? 'butir'))
            ->fillForm(fn (array $arguments): array => ['teks' => PotensiButir::query()->where('instrumen_id', $this->instrumenId)->find($arguments['id'] ?? 0)?->teks])
            ->schema([Textarea::make('teks')->label('Pernyataan')->required()->maxLength(1000)->rows(3)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(SimpanInstrumen::class), ['instrumen_id' => $this->instrumenId, 'butir' => [['id' => (int) ($arguments['id'] ?? 0), 'teks' => $data['teks']]]]));
    }

    public function dimensiAction(): Action
    {
        $kolom = ['kekuatan' => 'Kekuatan', 'media_belajar' => 'Media belajar', 'ekstrakurikuler' => 'Ekstrakurikuler', 'jurusan_kuliah' => 'Jurusan', 'karier_potensial' => 'Karier', 'saran' => 'Saran untuk orang tua', 'strategi_guru' => 'Strategi guru'];
        $ambil = fn (array $arguments): ?PotensiDimensi => PotensiDimensi::query()->where('instrumen_id', $this->instrumenId)->find($arguments['id'] ?? 0);

        return Action::make('dimensi')->label('Ubah')->size('sm')->color('gray')
            ->visible(fn (): bool => $this->instrumen() !== null && self::bolehUbah($this->instrumen()->unit_id))
            ->modalHeading(fn (array $arguments): string => 'Ubah dimensi '.($ambil($arguments)->nama ?? ''))
            ->fillForm(fn (array $arguments): array => ['nama' => $ambil($arguments)?->nama, ...array_intersect_key($ambil($arguments)->deskripsi ?? [], $kolom)])
            ->schema([TextInput::make('nama')->label('Nama')->required()->maxLength(100), ...array_map(fn (string $k, string $l): Textarea => Textarea::make($k)->label($l)->rows(2)->maxLength(3000), array_keys($kolom), $kolom)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(SimpanInstrumen::class), ['instrumen_id' => $this->instrumenId, 'dimensi' => [['id' => (int) ($arguments['id'] ?? 0), 'nama' => $data['nama'], 'deskripsi' => array_diff_key($data, ['nama' => 1])]]]));
    }

    public function teksAction(): Action
    {
        $ambil = fn (array $arguments): ?PotensiTeks => PotensiTeks::untuk((int) $this->unit, $this->teks)->get($arguments['kunci'] ?? '');

        return Action::make('teks')->label('Ubah')->size('sm')->color('gray')->modalHeading('Ubah teks untuk unit ini')
            ->modalDescription('Perubahan hanya berlaku di unit terpilih. Isian dalam kurung kurawal, misalnya {nama}, diganti otomatis.')
            ->fillForm(fn (array $arguments): array => ['judul' => $ambil($arguments)?->judul, 'isi' => $ambil($arguments)?->isi, 'bidang' => $ambil($arguments)->data['bidang'] ?? null])
            ->schema([
                TextInput::make('judul')->label('Judul')->maxLength(200)->visible(fn (): bool => $this->teks !== 'template_narasi' && $this->teks !== 'flag'),
                Textarea::make('isi')->label('Isi')->required()->rows(5)->maxLength(5000),
                TextInput::make('bidang')->label('Bidang')->maxLength(500)->visible(fn (): bool => $this->teks === 'arketipe'),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(SimpanTeksPotensi::class), ['unit_id' => (int) $this->unit, 'kategori' => $this->teks, 'kunci' => $arguments['kunci'] ?? '', ...Aksi::polos($data)]));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $kategori = isset(self::KATEGORI[$this->teks]) ? $this->teks : null;
        $i = $kategori === null ? $this->instrumen() : null;

        return [
            'i' => $i, 'ubah' => $i !== null && self::bolehUbah($i->unit_id), 'namaDimensi' => $i === null ? [] : $i->dimensiPakai()->pluck('nama', 'kode')->all(),
            'daftar' => PotensiInstrumen::query()->with('unit')->withCount(['butir', 'butir as butir_aktif' => fn ($q) => $q->where('aktif', true)])->orderBy('urut')->orderBy('unit_id')->get(),
            'kategori' => $kategori, 'daftarTeks' => $kategori === null ? collect() : PotensiTeks::untuk((int) $this->unit, $kategori), 'units' => Pilihan::unit(),
        ];
    }
}
