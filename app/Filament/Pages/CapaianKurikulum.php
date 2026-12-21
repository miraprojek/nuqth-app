<?php

namespace App\Filament\Pages;

use App\Enums\JalurKurikulum;
use App\Enums\Semester;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\TahunAjaran;
use App\Queries\Kurikulum\CapaianKurikulum as KueriCapaian;
use App\Support\AksesKelas;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Dasbor Capaian Kurikulum (Tahap 12B, D-143): persentase silabus & target pertemuan per jalur, bidang studi/mapel,
 * guru, dan rombel. Guru hanya melihat capaian mapel yang diampunya.
 */
class CapaianKurikulum extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Capaian Kurikulum';

    protected static ?string $title = 'Capaian Kurikulum';

    protected static ?string $slug = 'kurikulum/capaian';

    protected static ?int $navigationSort = 15;

    protected string $view = 'filament.pages.kurikulum.capaian';

    #[Url]
    public ?string $ta = null;

    #[Url]
    public ?int $semester = null;

    #[Url]
    public string $jalur = '';

    #[Url]
    public string $rinci = 'bidang';

    public static function canAccess(): bool
    {
        return Aksi::bisa('capaian_kurikulum.view');
    }

    public function mount(): void
    {
        $this->ta ??= SilabusTingkat::tahunAktif();

        if (Semester::tryFrom((int) $this->semester) === null) {
            $aktif = TahunAjaran::query()->withoutGlobalScopes()->where('nama', (string) $this->ta)->where('is_aktif', true)->first();
            $this->semester = ($aktif->semester_aktif ?? Semester::Ganjil)->value;
        }
    }

    public function pilihSemester(int $semester): void
    {
        $this->semester = $semester === 2 ? 2 : 1;
    }

    public function pilihJalur(string $jalur): void
    {
        $this->jalur = JalurKurikulum::tryFrom($jalur)->value ?? '';
    }

    public function pilihRinci(string $rinci): void
    {
        $this->rinci = $rinci === 'mapel' ? 'mapel' : 'bidang';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = auth()->user();
        // Tanpa hak melihat seluruh unit: hanya mapel yang diampu sendiri.
        $sendiri = $user !== null && ! $user->can(AksesKelas::IZIN_UNIT);

        return [
            'data' => app(KueriCapaian::class)->ringkas(
                (string) $this->ta, Semester::tryFrom((int) $this->semester) ?? Semester::Ganjil, JalurKurikulum::tryFrom($this->jalur),
                $sendiri ? (AksesKelas::pegawaiId($user->id) ?? 0) : null,
            ),
            'sendiri' => $sendiri,
            'pilihanTahun' => SilabusTingkat::pilihanTahun(),
            'pilihanJalur' => ['' => 'Semua', 'biasa' => 'TMI Biasa', 'intensif' => 'TMI Intensif', 'formal' => 'Formal'],
        ];
    }
}
