<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Tahfidz\BatalkanSetoran;
use App\Actions\Tahfidz\CatatSetoranHafalan;
use App\Enums\JenisSetoran;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\HalaqahAnggota;
use App\Models\SetoranHafalan as ModelSetoran;
use App\Models\TahfidzCapaian;
use App\Support\Tahfidz\Mushaf;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Input setoran hafalan per halaqah (SPEC §6.7): satu baris per santri, divalidasi terhadap data mushaf
 * (6.236 ayat) di Action CatatSetoranHafalan. Dirancang untuk HP pembimbing (Zona Operasional).
 */
class SetoranHafalan extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Tahfidz';

    protected static ?string $navigationLabel = 'Setoran Hafalan';

    protected static ?string $title = 'Setoran Hafalan';

    protected static ?string $slug = 'setoran-hafalan';

    protected static ?int $navigationSort = 51;

    protected string $view = 'filament.pages.pembinaan.setoran-hafalan';

    #[Url(as: 'halaqah')]
    public ?int $halaqahId = null;

    public string $tanggal = '';

    public string $jenis = 'ziyadah';

    /** @var array<int, array<string, mixed>> santri_id => isian baris */
    public array $isian = [];

    /** @var array<int, string> santri_id => pesan galat */
    public array $galat = [];

    public static function canAccess(): bool
    {
        return Aksi::bisa('tahfidz.setoran');
    }

    public function mount(): void
    {
        $this->tanggal = today()->toDateString();
        $pilihan = ProgresTahfidz::pilihanHalaqah();
        $this->halaqahId ??= count($pilihan) === 1 ? (int) array_key_first($pilihan) : null;
        $this->siapkan();
    }

    public function updatedHalaqahId(): void
    {
        $this->siapkan();
    }

    public function updatedJenis(): void
    {
        $this->siapkan();
    }

    /** Isi saran "lanjut dari" untuk ziyadah: ayat setelah hafalan terakhir. */
    public function siapkan(): void
    {
        $this->isian = [];
        $this->galat = [];

        foreach ($this->anggota() as $a) {
            $saran = $this->jenis === JenisSetoran::Ziyadah->value ? $this->saranLanjut($a->santri_id) : null;
            $this->isian[$a->santri_id] = [
                'surah_awal' => $saran[0] ?? null, 'ayat_awal' => $saran[1] ?? null,
                'surah_akhir' => $saran[0] ?? null, 'ayat_akhir' => null,
                'nilai_kelancaran' => null, 'nilai_tajwid' => null, 'catatan' => null,
            ];
        }
    }

    /** @return array{0: int, 1: int}|null */
    private function saranLanjut(int $santriId): ?array
    {
        $akhir = ModelSetoran::query()->where('santri_id', $santriId)->where('jenis', JenisSetoran::Ziyadah->value)
            ->where('lulus', true)->latest('tanggal')->latest('id')->value('indeks_akhir');

        if ($akhir === null || (int) $akhir >= Mushaf::JUMLAH_AYAT) {
            return null;
        }

        return Mushaf::posisi((int) $akhir + 1);
    }

    /** @return Collection<int, HalaqahAnggota> */
    private function anggota(): Collection
    {
        if ($this->halaqahId === null || ! array_key_exists($this->halaqahId, ProgresTahfidz::pilihanHalaqah())) {
            return collect();
        }

        return HalaqahAnggota::query()->with(['santri' => fn ($q) => $q->withoutGlobalScope('kelas')])
            ->where('halaqah_id', $this->halaqahId)->whereNull('selesai')->get()
            ->sortBy(fn (HalaqahAnggota $a): string => $a->santri->nama)->values();
    }

    public function simpan(): void
    {
        $entri = [];
        $urutan = [];

        foreach ($this->isian as $santriId => $baris) {
            if (blank($baris['ayat_akhir'] ?? null)) {
                continue;
            }

            $urutan[] = (int) $santriId;
            $entri[] = [
                'santri_id' => (int) $santriId,
                ...array_map(fn (mixed $v): mixed => is_string($v) && is_numeric($v) ? (int) $v : $v, array_filter($baris, fn (mixed $v): bool => $v !== null && $v !== '')),
            ];
        }

        $this->galat = [];

        if ($entri === []) {
            Aksi::beritahuGagal('Isi minimal satu baris (ayat akhir dan nilai) sebelum menyimpan.');

            return;
        }

        try {
            $hasil = Aksi::jalankan(app(CatatSetoranHafalan::class), [
                'tanggal' => $this->tanggal, 'jenis' => $this->jenis, 'halaqah_id' => $this->halaqahId, 'entri' => $entri,
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $kunci => $pesan) {
                if (preg_match('/entri\.(\d+)\./', $kunci, $m) === 1 && isset($urutan[(int) $m[1]])) {
                    $this->galat[$urutan[(int) $m[1]]] ??= (string) $pesan[0];
                } else {
                    Aksi::beritahuGagal((string) $pesan[0]);
                }
            }

            return;
        } catch (AuthorizationException $e) {
            Aksi::beritahuGagal($e->getMessage());

            return;
        }

        if ($hasil->isOk()) {
            $n = Notification::make()->title((string) $hasil->message);
            ($hasil->warnings !== [] ? $n->warning()->body($hasil->warnings[0]) : $n->success())->send();
            $this->siapkan();
        }
    }

    public function batalkanAction(): Action
    {
        return Action::make('batalkan')->label('Batalkan')->icon(Heroicon::OutlinedNoSymbol)->color('danger')->size('sm')->link()
            ->modalHeading('Batalkan setoran')
            ->schema([TextInput::make('alasan')->label('Alasan pembatalan')->required()->minLength(5)->maxLength(255)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(BatalkanSetoran::class), ['id' => (int) $arguments['id'], 'alasan' => $data['alasan']]));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $anggota = $this->anggota();
        $capaian = TahfidzCapaian::query()->whereIn('santri_id', $anggota->pluck('santri_id'))->get()->keyBy('santri_id');

        return [
            'halaqahPilihan' => ProgresTahfidz::pilihanHalaqah(),
            'jenisPilihan' => collect(JenisSetoran::cases())->mapWithKeys(fn (JenisSetoran $j): array => [$j->value => $j->getLabel()])->all(),
            'anggota' => $anggota,
            'capaian' => $capaian,
            'surah' => Mushaf::pilihanSurah(),
            'riwayat' => $this->halaqahId === null ? collect() : ModelSetoran::query()->with('santri')
                ->where('halaqah_id', $this->halaqahId)->whereDate('tanggal', $this->tanggal)->latest('id')->limit(60)->get(),
            'nilaiLulus' => (int) pengaturan('tahfidz.nilai_lulus', 70),
        ];
    }
}
