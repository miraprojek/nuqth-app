<?php

namespace App\Filament\Pages;

use App\Actions\Akademik\KenaikanKelasMassal;
use App\Agent\ActionRunner;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Kelas;
use App\Models\Santri;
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
 * Pratinjau (Action yang sama via dry-run) → Proses.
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

    public function isiSaran(): void
    {
        $this->items = [];
        $this->pratinjau = null;
        $this->galat = [];
        $asal = $this->asal();

        if ($asal === null) {
            return;
        }

        $tujuan = $this->kelasTujuan($asal);
        $tingkatAkhir = (int) Kelas::query()->where('unit_id', $asal->unit_id)->where('tahun_ajaran_id', $asal->tahun_ajaran_id)->max('tingkat');
        $saran = KenaikanKelasMassal::saran($asal, $tujuan, $tingkatAkhir);

        foreach (KenaikanKelasMassal::anggota($asal) as $s) {
            $this->items[$s->id] = $saran;
        }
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
            'items' => collect($this->items)->map(fn (array $i, int $sid): array => [
                'santri_id' => $sid,
                'aksi' => $i['aksi'],
                'kelas_tujuan_id' => $i['aksi'] === 'lulus' || blank($i['kelas_tujuan_id'] ?? null) ? null : (int) $i['kelas_tujuan_id'],
            ])->values()->all(),
        ];

        $this->galat = [];

        try {
            $hasil = app(ActionRunner::class)->run(app(KenaikanKelasMassal::class), Aksi::actor(), $input, $dryRun);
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

    private function asal(): ?Kelas
    {
        return $this->kelasAsal === null ? null : Kelas::query()->with('tahunAjaran')->find($this->kelasAsal);
    }

    /** @return Collection<int, Kelas> */
    private function kelasTujuan(Kelas $asal): Collection
    {
        return Kelas::query()
            ->with('tahunAjaran')
            ->where('unit_id', $asal->unit_id)
            ->whereHas('tahunAjaran', fn ($q) => $q->whereNull('ditutup_pada')->where('mulai', '>', $asal->tahunAjaran->mulai))
            ->orderBy('tingkat')->orderBy('nama')
            ->get();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $asal = $this->asal();

        return [
            'pilihanAsal' => Pilihan::kelas(),
            'asalTerpilih' => $asal,
            'tujuan' => $asal === null ? [] : $this->kelasTujuan($asal)->mapWithKeys(fn (Kelas $k): array => [$k->id => $k->nama.' ('.$k->tahunAjaran->nama.')'])->all(),
            'santri' => $this->items === [] ? collect() : Santri::query()->whereKey(array_keys($this->items))->orderBy('nama')->get(),
        ];
    }
}
