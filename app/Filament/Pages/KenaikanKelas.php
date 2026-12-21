<?php

namespace App\Filament\Pages;

use App\Actions\Akademik\KenaikanDuaJalur;
use App\Actions\Akademik\KenaikanKelasMassal;
use App\Agent\ActionRunner;
use App\Enums\StatusKelasSantri;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Support\Akademik\Periode;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Kenaikan kelas massal (SPEC §6.1): pilih kelas asal → atur naik/tinggal/lulus per santri →
 * Pratinjau (Action yang sama via dry-run) → Proses. Opsi "dua jalur" memproses rombel pasangan (pondok ↔ formal)
 * peserta yang sama dalam satu transaksi (D-137).
 */
class KenaikanKelas extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Kenaikan Kelas';

    protected static ?string $title = 'Kenaikan Kelas';

    protected static ?string $slug = 'kenaikan-kelas';

    protected static ?int $navigationSort = 45;

    protected string $view = 'filament.pages.kenaikan-kelas';

    #[Url]
    public ?int $kelasAsal = null;

    public ?string $tanggal = null;

    /** @var array<int, array{aksi: string, kelas_tujuan_id: int|string|null}> */
    public array $items = [];

    /** Proses rombel jalur lain (pondok ↔ formal) sekaligus. */
    public bool $duaJalur = false;

    /** @var array<int, array{kelas_asal_id: int, aksi: string, kelas_tujuan_id: int|string|null}> */
    public array $itemsLain = [];

    /** @var array<string, mixed>|null */
    public ?array $pratinjau = null;

    /** @var list<string> */
    public array $galat = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('kenaikan_kelas.run') ?? false;
    }

    public function mount(): void
    {
        $this->tanggal = now()->toDateString();
        $this->isiSaran();
    }

    public function updatedKelasAsal(): void
    {
        $this->isiSaran();
    }

    public function updatedItems(): void
    {
        $this->pratinjau = null;
        $this->galat = [];
    }

    public function updatedItemsLain(): void
    {
        $this->updatedItems();
    }

    public function updatedDuaJalur(): void
    {
        $this->updatedItems();
        $this->isiSaranLain();
    }

    public function isiSaran(): void
    {
        $this->items = [];
        $this->pratinjau = null;
        $this->galat = [];
        $asal = $this->asal();

        if ($asal === null) {
            return;
        }

        $saran = $this->saran($asal);

        foreach (KenaikanKelasMassal::anggota($asal) as $s) {
            $this->items[$s->id] = $saran;
        }

        $this->isiSaranLain();
    }

    /** Rombel pasangan tiap santri pada tahun ajaran setara, beserta saran naiknya. */
    private function isiSaranLain(): void
    {
        $this->itemsLain = [];
        $asal = $this->asal();

        if (! $this->duaJalur || $asal === null) {
            return;
        }

        $pasangan = KelasSantri::query()->whereIn('santri_id', array_keys($this->items))->where('status', StatusKelasSantri::Aktif->value)
            ->where('tipe_rombel', '!=', $asal->tipe_rombel->value)->pluck('kelas_id', 'santri_id');
        $kelas = Kelas::query()->with('tahunAjaran')->whereIn('id', $pasangan->unique()->values())
            ->whereIn('tahun_ajaran_id', Periode::setara($asal->tahun_ajaran_id))->get()->keyBy('id');
        $saran = $kelas->map(fn (Kelas $k): array => ['kelas_asal_id' => $k->id, ...$this->saran($k)]);

        foreach ($pasangan as $santriId => $kelasId) {
            if ($saran->has($kelasId)) {
                $this->itemsLain[(int) $santriId] = $saran[$kelasId];
            }
        }
    }

    /** @return array{aksi: string, kelas_tujuan_id: int|null} */
    private function saran(Kelas $asal): array
    {
        $akhir = (int) Kelas::query()->where('unit_id', $asal->unit_id)->where('tahun_ajaran_id', $asal->tahun_ajaran_id)
            ->where('tipe_rombel', $asal->tipe_rombel->value)->max('tingkat');

        $tujuan = $this->kelasTujuan($asal);

        // Tingkat teratas tahun ini belum tentu tingkat akhir: kelas di atasnya bisa baru dibuka tahun depan. TMI selalu berakhir di 6.
        return KenaikanKelasMassal::saran($asal, $tujuan, max($akhir, (int) $tujuan->max('tingkat'), $asal->program === null ? 0 : 6));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pratinjau')
                ->label('Pratinjau')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->disabled(fn (): bool => $this->items === [])
                ->action(fn () => $this->jalankan(true)),
            Action::make('proses')
                ->label('Proses kenaikan')
                ->icon(Heroicon::OutlinedCheck)
                ->color('success')
                ->visible(fn (): bool => $this->pratinjau !== null && $this->galat === [])
                ->requiresConfirmation()
                ->modalDescription('Riwayat kelas lama ditutup dan santri dipindahkan sesuai pratinjau. Proses ini tercatat di audit.')
                ->action(fn () => $this->jalankan(false)),
        ];
    }

    private function jalankan(bool $dryRun): void
    {
        $asal = $this->asal();

        if ($asal === null) {
            return;
        }

        $input = [
            'kelas_asal_id' => $asal->id,
            'tanggal' => $this->tanggal,
            'items' => self::itemAksi($this->items),
        ];
        $action = app(KenaikanKelasMassal::class);

        if ($this->duaJalur && $this->itemsLain !== []) {
            $action = app(KenaikanDuaJalur::class);
            $lain = collect($this->itemsLain)->groupBy('kelas_asal_id', true)
                ->map(fn ($baris, int $kelasId): array => ['kelas_asal_id' => $kelasId, 'items' => self::itemAksi($baris->all())])->values()->all();
            $input = ['tanggal' => $this->tanggal, 'proses' => [Arr::except($input, 'tanggal'), ...$lain]];
        }

        $this->galat = [];

        try {
            $hasil = app(ActionRunner::class)->run($action, Aksi::actor(), $input, $dryRun);
        } catch (ValidationException $e) {
            $this->pratinjau = null;
            $this->galat = array_values(Arr::flatten($e->errors()));

            return;
        } catch (AuthorizationException $e) {
            Aksi::beritahuGagal($e->getMessage());

            return;
        }

        if (! $hasil->isOk()) {
            Aksi::beritahuGagal((string) $hasil->message);

            return;
        }

        /** @var array<string, mixed> $data */
        $data = $hasil->data;
        $this->pratinjau = [...$data, 'dry_run' => $dryRun, 'pesan' => $hasil->message];

        if (! $dryRun) {
            Notification::make()->title((string) $hasil->message)->success()->send();
            $this->isiSaran();
            $this->pratinjau = [...$data, 'dry_run' => false, 'pesan' => $hasil->message];
        }
    }

    /**
     * @param  array<int, array{aksi: string, kelas_tujuan_id: int|string|null}>  $items
     * @return list<array{santri_id: int, aksi: string, kelas_tujuan_id: int|null}>
     */
    private static function itemAksi(array $items): array
    {
        return array_map(fn (int $sid, array $i): array => [
            'santri_id' => $sid,
            'aksi' => $i['aksi'],
            'kelas_tujuan_id' => $i['aksi'] === 'lulus' || blank($i['kelas_tujuan_id'] ?? null) ? null : (int) $i['kelas_tujuan_id'],
        ], array_keys($items), $items);
    }

    private function asal(): ?Kelas
    {
        return $this->kelasAsal === null ? null : Kelas::query()->with('tahunAjaran')->find($this->kelasAsal);
    }

    /** @return Collection<int, Kelas> */
    private function kelasTujuan(Kelas $asal): Collection
    {
        return Kelas::query()
            ->with('tahunAjaran')
            ->where('unit_id', $asal->unit_id)->where('tipe_rombel', $asal->tipe_rombel->value)->where('program', $asal->program?->value)
            ->whereHas('tahunAjaran', fn ($q) => $q->whereNull('ditutup_pada')->where('mulai', '>', $asal->tahunAjaran->mulai))
            ->orderBy('tingkat')->orderBy('nama')
            ->get();
    }

    /** @return array<int, string> */
    private function pilihanTujuan(Kelas $asal): array
    {
        return $this->kelasTujuan($asal)->mapWithKeys(fn (Kelas $k): array => [$k->id => $k->nama.' ('.$k->tahunAjaran->nama.')'])->all();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $asal = $this->asal();
        $kelasLain = Kelas::query()->with('tahunAjaran')->whereIn('id', array_unique(array_column($this->itemsLain, 'kelas_asal_id')))->get()->keyBy('id');

        return [
            'kelasLain' => $kelasLain,
            'tujuanLain' => $kelasLain->map(fn (Kelas $k): array => $this->pilihanTujuan($k))->all(),
            'pilihanAsal' => Pilihan::kelas(),
            'asalTerpilih' => $asal,
            'tujuan' => $asal === null ? [] : $this->pilihanTujuan($asal),
            'santri' => $this->items === [] ? collect() : Santri::query()->whereKey(array_keys($this->items))->orderBy('nama')->get(),
        ];
    }
}
