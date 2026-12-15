<?php

namespace App\Filament\Pages\Keuangan;

use App\Accounting\TutupBuku as Penutup;
use App\Actions\Keuangan\AjukanTutupBuku;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusPersetujuan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\PeriodeAkuntansi;
use App\Models\Persetujuan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Tutup buku bulanan/tahunan (SPEC §9 butir 4): berurutan, setelah periode berakhir, dengan ringkasan dampak,
 * diajukan bendahara lalu disetujui Mudir. Desember membuat jurnal penutupan ke aset neto per dana.
 */
class TutupBuku extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLockClosed;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Tutup Buku';

    protected static ?string $title = 'Tutup Buku';

    protected static ?string $slug = 'keuangan/tutup-buku';

    protected static ?int $navigationSort = 75;

    protected string $view = 'filament.pages.keuangan.tutup-buku';

    public int $tahun;

    public static function canAccess(): bool
    {
        return Aksi::bisa('keuangan.view') || Aksi::bisa('keuangan.tutup_buku') || Aksi::bisa('keuangan.tutup_buku_setujui');
    }

    public function mount(): void
    {
        $this->tahun = (int) now()->year;
    }

    public function getSubheading(): ?string
    {
        return 'Periode yang ditutup terkunci dari posting baru. Tutup berurutan; koreksi sesudahnya memakai jurnal pembalik.';
    }

    public function ajukanAction(): Action
    {
        return Action::make('ajukan')->label('Ajukan tutup buku')->icon(Heroicon::OutlinedLockClosed)->size('sm')
            ->visible(fn (): bool => Aksi::bisa('keuangan.tutup_buku'))
            ->modalHeading(fn (array $arguments): string => 'Tutup buku '.Carbon::create((int) $arguments['tahun'], (int) $arguments['bulan'], 1)->translatedFormat('F Y'))
            ->modalContent(fn (array $arguments): View => self::dampak((int) $arguments['tahun'], (int) $arguments['bulan']))
            ->schema([Textarea::make('alasan')->label('Catatan untuk pemutus (opsional)')->rows(2)->maxLength(500)])
            ->modalSubmitActionLabel('Ajukan untuk disetujui')
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(AjukanTutupBuku::class), [
                'tahun' => (int) $arguments['tahun'], 'bulan' => (int) $arguments['bulan'], ...Aksi::polos($data),
            ]));
    }

    public static function dampak(int $tahun, int $bulan): View
    {
        $cek = app(Penutup::class)->pemeriksaan($tahun, $bulan);

        return view('filament.keuangan.dampak', [
            'penghalang' => $cek['penghalang'],
            'dampak' => $cek['penghalang'] === [] ? [...$cek['dampak'], 'Pengajuan diputus oleh pejabat lain (pemisahan tugas).'] : [],
            'peringatan' => $cek['peringatan'],
        ]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $periode = PeriodeAkuntansi::query()->with('penutup')->where('tahun', $this->tahun)->get()->keyBy('bulan');
        $jurnal = DB::table('jurnal')->whereYear('tanggal', $this->tahun)
            ->selectRaw('MONTH(tanggal) AS bulan, COUNT(*) AS n')->groupByRaw('MONTH(tanggal)')->pluck('n', 'bulan');
        $menunggu = Persetujuan::query()->where('jenis', JenisPersetujuan::TutupBuku->value)->where('status', StatusPersetujuan::Menunggu->value)
            ->where('subjek_type', 'periode_akuntansi')->pluck('subjek_id')->all();
        $baris = [];

        foreach (range(1, 12) as $b) {
            $awal = Carbon::create($this->tahun, $b, 1);
            /** @var PeriodeAkuntansi|null $p */
            $p = $periode->get($b);
            $baris[] = [
                'bulan' => $b,
                'label' => $awal->translatedFormat('F Y'),
                'jurnal' => (int) ($jurnal[$b] ?? 0),
                'ditutup' => $p?->ditutup() ?? false,
                'info' => $p?->ditutup() ? 'Ditutup '.$p->ditutup_pada?->format('d/m/Y').($p->penutup ? ' oleh '.$p->penutup->name : '') : null,
                'menunggu' => $p !== null && in_array($p->id, $menunggu, true),
                'berjalan' => $awal->copy()->endOfMonth()->isFuture(),
            ];
        }

        return ['baris' => $baris, 'tahunPilihan' => range((int) now()->year, (int) now()->year - 4)];
    }
}
