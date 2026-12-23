<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Potensi\Grouping\SimpanGroupingPotensi;
use App\Enums\MetodeGrouping;
use App\Enums\RespondenPotensi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\PotensiGrouping;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Queries\Potensi\RekapPotensi;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\EksporPotensi;
use App\Support\Potensi\PembagiKelompok;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/** Auto-grouping: kelompok seimbang (HETEROGEN) atau per minat (HOMOGEN), bisa disunting, disimpan ke riwayat, dan diekspor (Tahap 12E-1). */
class KelompokPotensi extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Analisis Potensi';

    protected static ?string $navigationLabel = 'Auto-Grouping';

    protected static ?string $title = 'Auto-Grouping Kelompok Belajar';

    protected static ?string $slug = 'pembinaan/potensi-kelompok';

    protected static ?int $navigationSort = 63;

    protected string $view = 'filament.pages.potensi.kelompok';

    #[Url(as: 'sesi')]
    public string $sesi = '';

    #[Url]
    public string $kelas = '';

    public string $metode = 'HETEROGEN';

    public ?int $jumlah = 4;

    public ?int $kapasitas = null;

    public int $seed = 1;

    public string $nama = 'Kelompok belajar';

    #[Url(as: 'kelompok')]
    public ?int $groupingId = null;

    /** @var list<array{nama: string, kode: string|null, anggota: list<int>}> */
    public array $kelompok = [];

    /** @var list<int> */
    public array $sisa = [];

    public bool $disunting = false;

    public static function canAccess(): bool
    {
        return Aksi::bisa('potensi.grouping');
    }

    public function mount(): void
    {
        if ($this->groupingId !== null) {
            $this->muat($this->groupingId);
        }
    }

    public function updated(string $properti): void
    {
        if ($properti === 'sesi') {
            $this->kelas = '';
        }

        if (in_array($properti, ['sesi', 'kelas', 'metode'], true)) {
            $this->kosongkan();
        }
    }

    /** Pratinjau; seed yang sama selalu menghasilkan kelompok yang sama. */
    public function bagi(bool $acakUlang = false): void
    {
        [$s, $kelas] = $this->konteks();

        if ($s === null || $kelas === null) {
            Aksi::beritahuGagal('Pilih sesi dan kelas lebih dulu.');

            return;
        }

        $this->seed = $acakUlang ? random_int(1, 999999) : max(0, $this->seed);
        $siswa = PembagiKelompok::siswa($s, $kelas);

        if ($siswa === []) {
            Aksi::beritahuGagal('Belum ada hasil KM di kelas ini.');

            return;
        }

        $metode = MetodeGrouping::tryFrom($this->metode) ?? MetodeGrouping::Heterogen;
        $jumlah = $this->jumlah === null ? null : min(40, max(1, $this->jumlah));
        $r = PembagiKelompok::bagi($s, $siswa, $metode, $metode === MetodeGrouping::Heterogen ? min($jumlah ?? 1, count($siswa)) : $jumlah, $this->kapasitas === null ? null : min(60, max(1, $this->kapasitas)), $this->seed);
        $this->groupingId = null;
        $this->terapkan($r);
        $this->disunting = false;
    }

    /** Pindahkan anggota; indeks -1 berarti "belum berkelompok" (hanya untuk kelompok minat). */
    public function pindah(int $santriId, int $ke): void
    {
        $semua = [...array_merge([], ...array_column($this->kelompok, 'anggota')), ...$this->sisa];

        if (! in_array($santriId, $semua, true) || ($ke !== -1 && ! isset($this->kelompok[$ke]))) {
            return;
        }

        foreach ($this->kelompok as $i => $k) {
            $this->kelompok[$i]['anggota'] = array_values(array_diff($k['anggota'], [$santriId]));
        }

        $this->sisa = array_values(array_diff($this->sisa, [$santriId]));

        if ($ke === -1) {
            $this->sisa[] = $santriId;
        } else {
            $this->kelompok[$ke]['anggota'][] = $santriId;
        }

        $this->disunting = true;
    }

    public function simpan(): void
    {
        $r = Aksi::jalankanAtauBeritahu(app(SimpanGroupingPotensi::class), [
            'sesi_id' => (int) $this->sesi, 'kelas_id' => (int) $this->kelas, 'grouping_id' => $this->groupingId, 'nama' => $this->nama, 'metode' => $this->metode,
            'jumlah' => $this->jumlah, 'kapasitas' => $this->kapasitas, 'seed' => $this->seed, 'kelompok' => $this->kelompok,
        ]);

        if ($r !== null) {
            $this->groupingId = (int) $r->data['grouping_id'];
            $this->disunting = false;
        }
    }

    public function muat(int $id): void
    {
        $g = PotensiGrouping::query()->withoutGlobalScope('unit')->find($id);

        if ($g === null || ! AksesPotensi::bolehKelas(Aksi::actor(), $g->sesi_id, $g->kelas_id)) {
            $this->groupingId = null;

            return;
        }

        [$this->sesi, $this->kelas, $this->metode, $this->nama, $this->groupingId] = [(string) $g->sesi_id, (string) $g->kelas_id, $g->metode->value, $g->nama, $g->id];
        [$this->jumlah, $this->kapasitas, $this->seed] = [$g->parameter['jumlah'] ?? null, $g->parameter['kapasitas'] ?? null, (int) ($g->parameter['seed'] ?? 1)];
        $this->terapkan($g->hasil);
        $this->disunting = false;
    }

    /** @param  array<string, mixed>  $hasil */
    private function terapkan(array $hasil): void
    {
        $this->kelompok = array_values(array_map(fn (array $k): array => ['nama' => $k['nama'], 'kode' => $k['kode'] ?? null, 'anggota' => array_values($k['anggota'])], $hasil['kelompok']));
        $this->sisa = array_values($hasil['tanpa_kelompok'] ?? []);
    }

    private function kosongkan(): void
    {
        [$this->kelompok, $this->sisa, $this->groupingId, $this->disunting] = [[], [], null, false];
    }

    /** @return array{PotensiSesi|null, int|null} */
    private function konteks(): array
    {
        $actor = Aksi::actor();
        $s = is_numeric($this->sesi) ? AksesPotensi::sesi($actor)->with('instrumen')->find((int) $this->sesi) : null;

        return [$s, $s !== null && in_array((int) $this->kelas, AksesPotensi::kelasSesi($actor, $s), true) ? (int) $this->kelas : null];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $actor = Aksi::actor();
        [$s, $kelas] = $this->konteks();
        $siswa = $s === null || $kelas === null ? [] : array_column(PembagiKelompok::siswa($s, $kelas), null, 'id');
        $skor = null;

        if ($s !== null && $this->kelompok !== []) {
            try {
                $skor = PembagiKelompok::periksaSuntingan($s, array_values($siswa), MetodeGrouping::from($this->metode), $this->kelompok);
            } catch (ValidationException) {
                $skor = null; // susunan belum sah (mis. data hasil berubah); tombol simpan akan menjelaskan
            }
        }

        $g = $this->groupingId === null ? null : PotensiGrouping::query()->withoutGlobalScope('unit')->with(['sesi', 'kelas'])->find($this->groupingId);

        return [
            'pilihanSesi' => AksesPotensi::sesi($actor)->where('responden', RespondenPotensi::Santri->value)->whereHas('instrumen', fn ($q) => $q->withoutGlobalScope('unit')->where('jenis_analisis', 'KM'))->latest('id')->limit(100)->get()->pluck('nama', 'id')->all(),
            'pilihanKelas' => $s === null ? [] : RekapPotensi::pilihanKelas($s, AksesPotensi::kelasSesi($actor, $s)),
            'siswa' => $siswa, 'dimensi' => $s === null ? [] : PembagiKelompok::dimensi($s), 'skor' => $skor,
            'orang' => Santri::query()->withoutGlobalScopes()->whereIn('id', array_keys($siswa))->pluck('nama', 'id')->all(),
            'riwayat' => $s === null || $kelas === null ? collect() : PotensiGrouping::query()->withoutGlobalScope('unit')->where('sesi_id', $s->id)->where('kelas_id', $kelas)->latest('id')->limit(10)->get(),
            'tersimpan' => $g, 'teksWa' => $g === null || $this->disunting ? null : EksporPotensi::whatsapp($g),
        ];
    }
}
