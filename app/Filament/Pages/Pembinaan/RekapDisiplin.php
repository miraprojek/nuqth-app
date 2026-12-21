<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Bk\SelesaikanTindakanDisiplin;
use App\Enums\StatusSantri;
use App\Enums\StatusSuratPanggilan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Santri;
use App\Models\SuratPanggilan;
use App\Models\TindakanSantri;
use App\Support\Pembinaan\PoinDisiplin;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Rekap poin kedisiplinan per santri pada tahun ajaran aktif (SPEC §6.7 BK): poin pelanggaran − prestasi,
 * lampu lalu lintas terhadap ambang, dan tindakan disiplin yang menunggu penanganan.
 */
class RekapDisiplin extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'BK & Disiplin';

    protected static ?string $title = 'Rekap Poin & Disiplin';

    protected static ?string $slug = 'rekap-disiplin';

    protected static ?int $navigationSort = 70;

    protected string $view = 'filament.pages.pembinaan.rekap-disiplin';

    #[Url(as: 'kelas')]
    public ?int $kelasId = null;

    #[Url(as: 'lampu')]
    public string $lampu = '';

    public string $cari = '';

    public static function canAccess(): bool
    {
        return Aksi::bisa('bk.view');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = TindakanSantri::query()->where('status', 'perlu_tindak')->count();

        return $n > 0 ? (string) $n : null;
    }

    public function selesaikanAction(): Action
    {
        return Action::make('selesaikan')->label('Tandai selesai')->icon(Heroicon::OutlinedCheck)->size('sm')->link()
            ->visible(fn (): bool => Aksi::bisa('bk.catat'))
            ->schema([Textarea::make('catatan')->label('Catatan penanganan')->rows(3)->required()->minLength(3)->maxLength(1000)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(SelesaikanTindakanDisiplin::class), ['id' => (int) $arguments['id'], 'catatan' => $data['catatan']]));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $santri = Santri::query()->with('kelas')->where('status', StatusSantri::Aktif->value)
            ->when($this->kelasId, fn (Builder $q) => $q->anggotaRombel((int) $this->kelasId))
            ->when(trim($this->cari) !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('nama', 'like', '%'.trim($this->cari).'%')->orWhere('nis', 'like', '%'.trim($this->cari).'%')))
            ->orderBy('nama')->limit(500)->get();

        $baris = collect();

        foreach ($santri->groupBy('unit_id') as $unitId => $kelompok) {
            $poin = PoinDisiplin::banyak($kelompok->pluck('id')->map(fn ($id): int => (int) $id)->all(), PoinDisiplin::tahunAjaranAktif((int) $unitId));

            foreach ($kelompok as $s) {
                $p = $poin[$s->id];
                $berikut = PoinDisiplin::ambangBerikutnya((int) $unitId, $p['bersih']);
                $baris->push([
                    'santri' => $s, ...$p,
                    'lampu' => PoinDisiplin::lampu((int) $unitId, $p['bersih']),
                    'berikut' => $berikut === null ? null : ['label' => $berikut->label, 'sisa' => $berikut->poin_minimal - $p['bersih']],
                ]);
            }
        }

        $ringkas = $baris->countBy('lampu');
        $baris = $baris->when($this->lampu !== '', fn ($c) => $c->where('lampu', $this->lampu))
            ->filter(fn (array $b): bool => $this->lampu !== '' || $b['pelanggaran'] > 0 || $b['prestasi'] > 0 || $this->kelasId !== null || trim($this->cari) !== '')
            ->sortByDesc('bersih')->values();

        return [
            'baris' => $baris,
            'ringkas' => $ringkas,
            'kelasPilihan' => Pilihan::kelas(),
            'tindakan' => TindakanSantri::query()->with(['santri', 'suratPanggilan'])->where('status', 'perlu_tindak')->latest('tanggal')->limit(50)->get(),
            'suratBerjalan' => SuratPanggilan::query()->whereIn('status', [StatusSuratPanggilan::Draf->value, StatusSuratPanggilan::Terbit->value, StatusSuratPanggilan::Terkirim->value])->count(),
        ];
    }

    /** Label lampu TANPA simbol: simbol dipasang oleh <x-nq.status> (tepat satu simbol, D-115) atau simbolLampu(). */
    public static function labelLampu(string $lampu): string
    {
        return match ($lampu) {
            'danger' => 'Perlu panggilan',
            'warn' => 'Perlu pembinaan',
            default => 'Aman',
        };
    }

    /** Simbol tunggal untuk chip saringan (bukan lencana). */
    public static function simbolLampu(string $lampu): string
    {
        return match ($lampu) {
            'danger' => '✕',
            'warn' => '▲',
            default => '✓',
        };
    }
}
