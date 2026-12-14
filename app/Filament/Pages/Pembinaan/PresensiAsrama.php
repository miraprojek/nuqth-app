<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Asrama\CatatPresensiAsrama;
use App\Enums\SesiAsrama;
use App\Enums\StatusPresensiAsrama;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Kamar;
use App\Models\KamarPenghuni;
use App\Models\PresensiAsrama as ModelPresensi;
use App\Support\Pembinaan\AksesPembinaan;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Presensi asrama malam & subuh per kamar (SPEC §6.7), mobile-first untuk musyrif: semua penghuni bawaan
 * "hadir", ketuk untuk mengubah. Santri berizin pulang/sakit diisi otomatis oleh Action.
 */
class PresensiAsrama extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMoon;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Asrama';

    protected static ?string $navigationLabel = 'Presensi Asrama';

    protected static ?string $title = 'Presensi Asrama';

    protected static ?string $slug = 'presensi-asrama';

    protected static ?int $navigationSort = 61;

    protected string $view = 'filament.pages.pembinaan.presensi-asrama';

    #[Url(as: 'kamar')]
    public ?int $kamarId = null;

    public string $tanggal = '';

    public string $sesi = 'malam';

    /** @var array<int, string> santri_id => status */
    public array $status = [];

    /** @var array<int, string> santri_id => keterangan */
    public array $keterangan = [];

    public bool $sudahTercatat = false;

    public static function canAccess(): bool
    {
        return Aksi::bisa('asrama.presensi');
    }

    public function mount(): void
    {
        $this->tanggal = today()->toDateString();
        $this->sesi = now()->hour < 12 ? SesiAsrama::Subuh->value : SesiAsrama::Malam->value;
        $kamar = self::pilihanKamar();
        $this->kamarId ??= count($kamar) === 1 ? (int) array_key_first($kamar) : null;
        $this->muat();
    }

    public function updated(string $properti): void
    {
        if (in_array($properti, ['kamarId', 'tanggal', 'sesi'], true)) {
            $this->muat();
        }
    }

    /** @return array<int, string> */
    public static function pilihanKamar(): array
    {
        $ids = AksesPembinaan::kamar(Aksi::actor());

        return Kamar::query()->with('gedung')->where('is_aktif', true)->when($ids !== null, fn (Builder $q) => $q->whereIn('id', $ids))
            ->get()->sortBy(fn (Kamar $k): string => $k->labelLengkap())
            ->mapWithKeys(fn (Kamar $k): array => [$k->id => $k->labelLengkap()])->all();
    }

    /** @return Collection<int, KamarPenghuni> */
    private function penghuni(): Collection
    {
        if ($this->kamarId === null || ! array_key_exists($this->kamarId, self::pilihanKamar())) {
            return collect();
        }

        return KamarPenghuni::query()->with(['santri' => fn ($q) => $q->withoutGlobalScopes(['unit', 'kelas'])])
            ->where('kamar_id', $this->kamarId)->whereDate('mulai', '<=', $this->tanggal)
            ->where(fn ($q) => $q->whereNull('selesai')->orWhereDate('selesai', '>=', $this->tanggal))
            ->get()->sortBy(fn (KamarPenghuni $p): string => $p->santri->nama)->values();
    }

    public function muat(): void
    {
        $tercatat = $this->kamarId === null ? collect() : ModelPresensi::query()->where('kamar_id', $this->kamarId)
            ->whereDate('tanggal', $this->tanggal)->where('sesi', $this->sesi)->get()->keyBy('santri_id');

        $this->sudahTercatat = $tercatat->isNotEmpty();
        $this->status = [];
        $this->keterangan = [];

        foreach ($this->penghuni() as $p) {
            /** @var ModelPresensi|null $r */
            $r = $tercatat->get($p->santri_id);
            $this->status[$p->santri_id] = $r?->status->value ?? StatusPresensiAsrama::Hadir->value;
            $this->keterangan[$p->santri_id] = (string) ($r->keterangan ?? '');
        }
    }

    public function semuaHadir(): void
    {
        foreach (array_keys($this->status) as $id) {
            $this->status[$id] = StatusPresensiAsrama::Hadir->value;
        }
    }

    public function simpan(): void
    {
        $entri = [];

        foreach ($this->status as $id => $st) {
            $entri[] = array_filter(['santri_id' => (int) $id, 'status' => $st, 'keterangan' => trim($this->keterangan[$id] ?? '') ?: null]);
        }

        try {
            $hasil = Aksi::jalankan(app(CatatPresensiAsrama::class), ['kamar_id' => $this->kamarId, 'tanggal' => $this->tanggal, 'sesi' => $this->sesi, 'entri' => $entri]);
        } catch (ValidationException $e) {
            Aksi::beritahuGagal((string) Arr::first(Arr::flatten($e->errors())));

            return;
        } catch (AuthorizationException $e) {
            Aksi::beritahuGagal($e->getMessage());

            return;
        }

        if ($hasil->isOk()) {
            $n = Notification::make()->title('Presensi '.SesiAsrama::from($this->sesi)->getLabel().' tersimpan');
            ($hasil->warnings !== [] ? $n->body(implode(' ', $hasil->warnings))->warning() : $n->success())->send();
            $this->muat();
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $rekap = array_count_values($this->status);

        return [
            'kamarPilihan' => self::pilihanKamar(),
            'penghuni' => $this->penghuni(),
            'statusPilihan' => StatusPresensiAsrama::cases(),
            'sesiPilihan' => SesiAsrama::cases(),
            'rekap' => $rekap,
        ];
    }
}
