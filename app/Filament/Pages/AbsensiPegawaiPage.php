<?php

namespace App\Filament\Pages;

use App\Actions\Kepegawaian\CatatAbsensiPegawai;
use App\Agent\ActionRunner;
use App\Enums\StatusAbsenPegawai;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\AbsensiPegawai;
use App\Models\Pegawai;
use App\Queries\RekapAbsensiPegawai;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/** Absensi ustadz & tendik per tanggal (manual, Fase 3A) + rekap bulan berjalan. */
class AbsensiPegawaiPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Absensi Pegawai';

    protected static ?string $title = 'Absensi Pegawai';

    protected static ?string $slug = 'absensi-pegawai';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.kehadiran.absensi-pegawai';

    #[Url]
    public ?string $tanggal = null;

    #[Url]
    public ?int $unit = null;

    /** @var array<int, array{status: string, jam_masuk: string|null, jam_pulang: string|null, keterangan: string|null}> */
    public array $baris = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('absensi_pegawai.view') ?? false;
    }

    public function mount(): void
    {
        $this->tanggal ??= Carbon::today()->toDateString();
        $this->muat();
    }

    public function updatedTanggal(): void
    {
        if ($this->tanggal > Carbon::today()->toDateString()) {
            $this->tanggal = Carbon::today()->toDateString();
        }

        $this->muat();
    }

    public function updatedUnit(): void
    {
        $this->muat();
    }

    public function semuaHadir(): void
    {
        foreach ($this->baris as $id => $b) {
            $this->baris[$id]['status'] = StatusAbsenPegawai::Hadir->value;
        }
    }

    public function simpan(): void
    {
        $entri = [];

        foreach ($this->baris as $id => $b) {
            if ($b['status'] === '') {
                continue;
            }

            $entri[] = [
                'pegawai_id' => (int) $id,
                'status' => $b['status'],
                'jam_masuk' => ($b['jam_masuk'] ?? null) ? substr((string) $b['jam_masuk'], 0, 5) : null,
                'jam_pulang' => ($b['jam_pulang'] ?? null) ? substr((string) $b['jam_pulang'], 0, 5) : null,
                'keterangan' => ($b['keterangan'] ?? null) ?: null,
            ];
        }

        if ($entri === []) {
            Aksi::beritahuGagal('Belum ada status yang diisi.');

            return;
        }

        try {
            $hasil = app(ActionRunner::class)->run(app(CatatAbsensiPegawai::class), Aksi::actor(), ['tanggal' => $this->tanggal, 'entri' => $entri]);
        } catch (ValidationException $e) {
            Aksi::beritahuGagal(implode(' ', array_unique(Arr::flatten($e->errors()))));

            return;
        } catch (AuthorizationException) {
            Aksi::beritahuGagal('Anda tidak berhak mencatat absensi pegawai ini.');

            return;
        }

        if (! $hasil->isOk()) {
            Aksi::beritahuGagal((string) $hasil->message);

            return;
        }

        Notification::make()->title($hasil->warnings[0] ?? $hasil->message ?? 'Tersimpan')->success()->send();
    }

    private function muat(): void
    {
        $pegawai = $this->pegawai();
        $ada = AbsensiPegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->whereDate('tanggal', (string) $this->tanggal)->whereIn('pegawai_id', $pegawai->modelKeys())->get()->keyBy('pegawai_id');

        $this->baris = $pegawai->mapWithKeys(fn (Pegawai $p): array => [$p->id => [
            'status' => $ada->get($p->id)?->status->value ?? '',
            'jam_masuk' => $ada->get($p->id)?->jam_masuk ? substr((string) $ada->get($p->id)->jam_masuk, 0, 5) : null,
            'jam_pulang' => $ada->get($p->id)?->jam_pulang ? substr((string) $ada->get($p->id)->jam_pulang, 0, 5) : null,
            'keterangan' => $ada->get($p->id)?->keterangan,
        ]])->all();
    }

    /** @return Collection<int, Pegawai> */
    private function pegawai(): Collection
    {
        return Pegawai::query()->with('user', 'unit')->where('is_aktif', true)
            ->when($this->unit !== null, fn ($q) => $q->where('unit_id', $this->unit))
            ->get()->sortBy(fn (Pegawai $p): string => $p->nama())->values();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $pegawai = $this->pegawai();
        $tgl = Carbon::parse((string) $this->tanggal);

        return [
            'pegawai' => $pegawai,
            'pilihanStatus' => StatusAbsenPegawai::cases(),
            'pilihanUnit' => Pilihan::unit(),
            'rekap' => app(RekapAbsensiPegawai::class)->untuk($pegawai->modelKeys(), $tgl->copy()->startOfMonth(), $tgl),
            'bulan' => $tgl->translatedFormat('F Y'),
            'bolehCatat' => auth()->user()?->can('absensi_pegawai.catat') ?? false,
        ];
    }
}
