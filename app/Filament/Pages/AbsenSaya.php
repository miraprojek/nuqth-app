<?php

namespace App\Filament\Pages;

use App\Enums\StatusSantri;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\AbsensiHarian;
use App\Models\Kelas;
use App\Models\Santri;
use App\Queries\HariEfektif;
use App\Queries\SesiMengajar;
use App\Support\AksesKelas;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Beranda absen ustadz (mobile-first, SPEC §2 prinsip 5): sesi mengajar hari ini & kelas perwalian.
 * Satu ketuk membuka layar absen kelas (AbsenKelas).
 */
class AbsenSaya extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Absen Saya';

    protected static ?string $title = 'Absen Saya';

    protected static ?string $slug = 'absen';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.kehadiran.absen-saya';

    #[Url]
    public ?int $kelasLain = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('absensi.catat_sesi') || $user->can('absensi.catat_harian'));
    }

    public function getSubheading(): string
    {
        return now()->translatedFormat('l, j F Y');
    }

    public function updatedKelasLain(): void
    {
        if ($this->kelasLain !== null) {
            $this->redirect(AbsenKelas::getUrl(['kelas' => $this->kelasLain]));
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $pegawaiId = $user === null ? null : AksesKelas::pegawaiId($user->id);
        $hariIni = Carbon::today();
        $efektif = app(HariEfektif::class);
        $libur = [];

        $sesi = $pegawaiId === null || ! $user->can('absensi.catat_sesi')
            ? collect()
            : app(SesiMengajar::class)->untukPegawai($pegawaiId, $hariIni)->map(function (array $s) use ($efektif, $hariIni, &$libur): array {
                $unitId = $s['jadwal']->kelas->unit_id;
                $s['libur'] = $libur[$unitId] ??= $efektif->alasanTidakEfektif($hariIni, $unitId);

                return $s;
            });

        $perwalian = collect();

        if ($pegawaiId !== null && $user->can('absensi.catat_harian')) {
            $perwalian = Kelas::query()->withoutGlobalScopes()->whereNull('deleted_at')->with('unit')
                ->where('wali_kelas_id', $pegawaiId)
                ->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))
                ->get()
                ->map(fn (Kelas $k): array => [
                    'kelas' => $k,
                    'santri' => Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('kelas_id', $k->id)->where('status', StatusSantri::Aktif->value)->count(),
                    'tercatat' => AbsensiHarian::query()->withoutGlobalScopes()->where('kelas_id', $k->id)->whereDate('tanggal', $hariIni)->count(),
                    'libur' => $efektif->alasanTidakEfektif($hariIni, $k->unit_id),
                ]);
        }

        $bolehSemuaKelas = $user !== null && $user->can('absensi.catat_harian') && $user->can(AksesKelas::IZIN_UNIT);

        return [
            'sesi' => $sesi,
            'perwalian' => $perwalian,
            'bukanPegawai' => $pegawaiId === null,
            'pilihanKelas' => $bolehSemuaKelas ? Pilihan::kelas() : [],
        ];
    }
}
