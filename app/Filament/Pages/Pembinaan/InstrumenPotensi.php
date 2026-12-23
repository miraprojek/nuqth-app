<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Potensi\Hasil\HitungUlangNormaPenalaran;
use App\Actions\Potensi\Master\SalinInstrumenUnit;
use App\Actions\Potensi\Master\SimpanInstrumen;
use App\Actions\Potensi\Master\SimpanTeksPotensi;
use App\Actions\Potensi\Master\ValidasiInstrumenPotensi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\PotensiButir;
use App\Models\PotensiDimensi;
use App\Models\PotensiInstrumen;
use App\Models\PotensiTeks;
use App\Queries\Potensi\RekapPotensi;
use App\Support\AksesUnit;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\SusunNarasiTerpadu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Master instrumen dan teks potensi (Tahap 12E-1). Bawaan hanya bisa diubah pemilik akses semua unit; unit lain bekerja di salinannya.
 * Kode dimensi butir tidak pernah bisa diubah di sini karena menentukan paritas skor (§A4).
 */
class InstrumenPotensi extends Page
{
    public const KATEGORI = ['template_narasi' => 'Template narasi', 'arketipe' => 'Arketipe pasangan', 'flag' => 'Catatan kualitas', 'konsep' => 'Lampiran konsep', 'saran_umum' => 'Saran umum', 'pertimbangan_karir' => 'Pertimbangan karier', 'disclaimer' => 'Catatan penafsiran', 'aturan_silang' => 'Aturan silang'];

    /** Asal teks: tiap jenis analisis punya teks sendiri, PROFIL untuk profil terpadu. */
    public const JENIS = ['KM' => 'Kecerdasan majemuk', 'EQ' => 'EQ', 'SQ' => 'SQ', 'PROFIL' => 'Profil terpadu'];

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
    public string $jenis = 'KM';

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

    /** Pindah ke kategori teks. Aturan silang hanya ada di profil terpadu. */
    public function pilihTeks(string $kategori): void
    {
        $this->teks = $kategori;
        $this->jenis = $kategori === 'aturan_silang' ? 'PROFIL' : (isset(self::JENIS[$this->jenis]) && ! in_array($kategori, ['arketipe', 'konsep', 'saran_umum', 'pertimbangan_karir'], true) ? $this->jenis : 'KM');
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

    public function bakukanAction(): Action
    {
        return Action::make('bakukan')->label('Bakukan')->icon(Heroicon::OutlinedCheckBadge)->color('gray')->requiresConfirmation()
            ->modalDescription('Instrumen disalin menjadi versi baru berstatus BAKU, dan versi ini tidak dipakai untuk sesi baru. Bila responden kurang dari 100 atau ada reliabilitas di bawah 0,70, alasannya wajib ditulis.')
            ->visible(fn (): bool => $this->instrumen()?->status_validasi === 'UJI_COBA' && self::bolehUbah($this->instrumen()->unit_id))
            ->schema([Textarea::make('alasan')->label('Alasan')->rows(2)->minLength(10)->maxLength(500)])
            ->action(function (array $data): void {
                $this->instrumenId = (int) Aksi::modal(app(ValidasiInstrumenPotensi::class), ['instrumen_id' => $this->instrumenId, ...Aksi::polos($data)])->data['instrumen_id'];
            });
    }

    public function normaAction(): Action
    {
        return Action::make('norma')->label('Hitung norma')->icon(Heroicon::OutlinedCalculator)->color('gray')
            ->modalDescription('Persentil dihitung dari peserta setingkat di unit terpilih. Kelompok dengan kurang dari 30 peserta tetap berstatus norma belum tersedia.')
            ->visible(fn (): bool => $this->instrumen()?->jenis_analisis === 'PENALARAN' && Aksi::bisa('potensi_bk.profil_susun') && AksesPotensi::bolehPenalaran(Aksi::actor()))
            ->schema([Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required()])
            ->action(fn (array $data) => Aksi::modal(app(HitungUlangNormaPenalaran::class), ['instrumen_id' => $this->instrumenId, 'unit_id' => $data['unit_id']]));
    }

    public function pakaiAction(): Action
    {
        $ambil = fn (array $arguments): ?PotensiButir => PotensiButir::query()->where('instrumen_id', $this->instrumenId)->find($arguments['id'] ?? 0);

        return Action::make('pakai')->label(fn (array $arguments): string => $ambil($arguments)?->aktif ? 'Nonaktifkan' : 'Aktifkan')->size('sm')->color('gray')->requiresConfirmation()
            ->visible(fn (): bool => $this->instrumen()?->status_validasi === 'UJI_COBA' && self::bolehUbah($this->instrumen()->unit_id))
            ->action(fn (array $arguments) => ($b = $ambil($arguments)) === null ? null : Aksi::modal(app(SimpanInstrumen::class), ['instrumen_id' => $this->instrumenId, 'butir' => [['id' => $b->id, 'teks' => $b->teks, 'aktif' => ! $b->aktif]]]));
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
        $lanjutan = $this->instrumen()?->jenis_analisis !== 'KM';
        $kolom = $lanjutan ? ['pengertian' => 'Pengertian', 'ciri_tinggi' => 'Ciri bila kuat', 'ciri_berkembang' => 'Ciri bila berkembang', 'saran_santri' => 'Saran untuk '.istilah('santri'), 'saran_wali' => 'Saran untuk '.istilah('wali'), 'strategi_ustadz' => 'Strategi '.istilah('ustadz')]
            : ['kekuatan' => 'Kekuatan', 'media_belajar' => 'Media belajar', 'ekstrakurikuler' => 'Ekstrakurikuler', 'jurusan_kuliah' => 'Jurusan', 'karier_potensial' => 'Karier', 'saran' => 'Saran untuk orang tua', 'strategi_guru' => 'Strategi guru'];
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
        $ambil = fn (array $arguments): ?PotensiTeks => PotensiTeks::untuk((int) $this->unit, $this->teks, $this->jenis)->get($arguments['kunci'] ?? '');

        return Action::make('teks')->label('Ubah')->size('sm')->color('gray')->modalHeading('Ubah teks untuk unit ini')
            ->modalDescription('Perubahan hanya berlaku di unit terpilih. Isian dalam kurung kurawal, misalnya {nama}, diganti otomatis.')
            ->fillForm(fn (array $arguments): array => ['judul' => $ambil($arguments)?->judul, 'isi' => $ambil($arguments)?->isi, 'bidang' => $ambil($arguments)->data['bidang'] ?? null])
            ->schema([
                TextInput::make('judul')->label('Judul')->maxLength(200)->visible(fn (): bool => $this->teks !== 'template_narasi' && $this->teks !== 'flag'),
                Textarea::make('isi')->label('Isi')->required()->rows(5)->maxLength(5000),
                TextInput::make('bidang')->label('Bidang')->maxLength(500)->visible(fn (): bool => $this->teks === 'arketipe'),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(SimpanTeksPotensi::class), ['unit_id' => (int) $this->unit, 'jenis_analisis' => $this->jenis, 'kategori' => $this->teks, 'kunci' => $arguments['kunci'] ?? '', ...Aksi::polos($data)]));
    }

    /** Ubah aturan silang, atau tambah yang baru bila dipanggil tanpa `kunci`. Berlaku untuk profil yang disusun sesudahnya. */
    public function aturanAction(): Action
    {
        $ambil = fn (array $arguments): ?PotensiTeks => isset($arguments['kunci']) ? PotensiTeks::untuk((int) $this->unit, 'aturan_silang', 'PROFIL')->get($arguments['kunci']) : null;

        return Action::make('aturan')->label(fn (array $arguments): string => isset($arguments['kunci']) ? 'Ubah' : 'Tambah aturan')->size('sm')->color('gray')
            ->modalHeading('Aturan silang')->modalDescription('Rekomendasi muncul di profil bila semua syaratnya terpenuhi. Berlaku untuk unit terpilih, pada profil yang disusun sesudah ini.')
            ->fillForm(fn (array $arguments): array => ['judul' => $ambil($arguments)?->judul, 'isi' => $ambil($arguments)?->isi, 'bidang' => $ambil($arguments)->data['bidang'] ?? null, 'aktif' => true,
                'syarat' => array_map(fn (array $s): array => [...$s, 'dimensi' => $s['sumber'].':'.$s['dimensi']], $ambil($arguments)->data['syarat'] ?? [[]])])
            ->schema([
                TextInput::make('judul')->label('Judul')->required()->maxLength(200),
                Textarea::make('isi')->label('Rekomendasi')->required()->rows(3)->maxLength(2000),
                Select::make('bidang')->label('Masuk ke bagian')->options(SusunNarasiTerpadu::BIDANG)->required(),
                Repeater::make('syarat')->label('Syarat (semua harus terpenuhi)')->minItems(1)->maxItems(4)->addActionLabel('Tambah syarat')->columns(2)->schema([
                    Select::make('dimensi')->label('Bidang')->options(fn (): array => $this->pilihanDimensi())->required()->columnSpanFull(),
                    TextInput::make('persen_di_atas')->label('Lebih dari (persen)')->numeric()->minValue(0)->maxValue(100),
                    TextInput::make('persen_maks')->label('Paling banyak (persen)')->numeric()->minValue(0)->maxValue(100),
                    Toggle::make('dominan')->label('Termasuk kecerdasan dominan (KM)'),
                ]),
                Toggle::make('aktif')->label('Aktif'),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(SimpanTeksPotensi::class), [
                'unit_id' => (int) $this->unit, 'jenis_analisis' => 'PROFIL', 'kategori' => 'aturan_silang', 'kunci' => $arguments['kunci'] ?? 'UNIT_'.Str::upper(Str::random(8)), ...$data,
                'syarat' => array_values(array_map(fn (array $s): array => Aksi::polos([...$s, 'sumber' => Str::before($s['dimensi'], ':'), 'dimensi' => Str::after($s['dimensi'], ':')]), $data['syarat'])),
            ]));
    }

    /** @return array<string, string> "KM:R" → "KM · Interpersonal" */
    private function pilihanDimensi(): array
    {
        return PotensiInstrumen::query()->withoutGlobalScope('unit')->with('dimensi')->whereNull('unit_id')->whereIn('jenis_analisis', ['KM', 'EQ', 'SQ'])->whereNull('dimensi_ref_id')->orderBy('urut')->get()
            ->flatMap(fn (PotensiInstrumen $i): array => $i->dimensi->mapWithKeys(fn (PotensiDimensi $d): array => ["{$i->jenis_analisis}:{$d->kode}" => "{$i->jenis_analisis} · {$d->nama}"])->all())->all();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $kategori = isset(self::KATEGORI[$this->teks]) ? $this->teks : null;
        $i = $kategori === null ? $this->instrumen() : null;

        return [
            'mutu' => $i === null || ($i->jenis_analisis === 'PENALARAN' && ! AksesPotensi::bolehPenalaran(Aksi::actor())) ? null : RekapPotensi::kualitasInstrumen($i),
            'i' => $i, 'ubah' => $i !== null && self::bolehUbah($i->unit_id), 'namaDimensi' => $i === null ? [] : $i->dimensiPakai()->pluck('nama', 'kode')->all(),
            'daftar' => PotensiInstrumen::query()->with('unit')->withCount(['butir', 'butir as butir_aktif' => fn ($q) => $q->where('aktif', true)])->orderBy('urut')->orderBy('unit_id')->get(),
            'kategori' => $kategori, 'daftarTeks' => $kategori === null ? collect() : PotensiTeks::untuk((int) $this->unit, $kategori, $this->jenis), 'units' => Pilihan::unit(),
        ];
    }
}
