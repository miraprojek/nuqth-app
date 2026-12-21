<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\GantiPengawas;
use App\Actions\Ujian\SimpanPengawas;
use App\Actions\Ujian\SusunPengawasOtomatis;
use App\Enums\ModaUjian;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Models\Pegawai;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Support\Ujian\PembagiPengawas;
use App\Support\Ujian\TataTulis;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Pengawas ujian tulis (Tahap 12C-2, D-152): Fair-Load otomatis dengan pratinjau, isian manual per ruang-sesi, cadangan,
 * penggantian beralasan, dan rekap beban per pegawai.
 */
class PengawasEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.pengawas';

    protected static ?string $navigationLabel = 'Pengawas';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedEye;

    /** @var array<string, mixed>|null */
    public ?array $pratinjau = null;

    protected static function modaHalaman(): array
    {
        return [ModaUjian::Tulis, ModaUjian::Campuran];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('susun')->label('Bagi otomatis')->icon(Heroicon::OutlinedSparkles)->visible(fn (): bool => $this->terbuka())
                ->modalDescription('Beban dibagi merata; pengampu mapel tidak mengawasi ruang mapelnya; jam CBT, event lain, dan penguji lisan dihindari. Hasilnya tampil dulu sebagai pratinjau.')
                ->schema([Toggle::make('ulang')->label('Bagi ulang yang tidak terkunci')->default(true)])
                ->modalSubmitActionLabel('Lihat pratinjau')
                ->action(function (array $data): void {
                    try {
                        $hasil = Aksi::jalankan(app(SusunPengawasOtomatis::class), ['ujian_event_id' => $this->event()->id, 'ulang' => (bool) ($data['ulang'] ?? true)], dryRun: true);
                        $this->pratinjau = [...$hasil->data, 'ulang' => (bool) ($data['ulang'] ?? true)];
                    } catch (ValidationException $e) {
                        Aksi::beritahuGagal(implode(' ', array_merge(...array_values($e->errors()))));
                    }
                }),
        ];
    }

    public function isiAction(): Action
    {
        return Action::make('isi')->visible(fn (): bool => $this->terbuka())
            ->modalHeading(fn (array $arguments): string => isset($arguments['rs']) ? 'Pengawas '.(UjianRuangSesi::query()->with('ruang')->find($arguments['rs'])?->ruang->nama ?? '') : 'Pengawas cadangan')
            ->fillForm(fn (array $arguments): array => ['pegawai_ids' => $this->tempat($arguments)->pluck('pegawai_id')->all()])
            ->schema([Select::make('pegawai_ids')->label('Pengawas')->multiple()->searchable()->options(fn (): array => $this->pilihanPegawai())
                ->helperText('Penugasan manual dikunci, tidak digeser Bagi otomatis.')])
            ->action(fn (array $data, array $arguments) => $this->kerjakan(app(SimpanPengawas::class), [
                'tanggal' => $arguments['tanggal'], 'sesi_ke' => (int) $arguments['sesi'], 'ujian_ruang_sesi_id' => $arguments['rs'] ?? null,
                'pegawai_ids' => array_values(array_map(intval(...), $data['pegawai_ids'] ?? [])),
            ]));
    }

    public function gantiAction(): Action
    {
        return Action::make('ganti')->visible(fn (): bool => $this->terbuka())->color('danger')
            ->modalHeading('Ganti pengawas')
            ->modalDescription(fn (array $arguments): string => 'Menggantikan '.(UjianSesiPengawas::query()->with('pegawai.user')->find($arguments['id'] ?? 0)?->pegawai->nama() ?? '').'. Cadangan sesi ini diutamakan.')
            ->schema([
                Select::make('pegawai_id')->label('Pengganti')->required()->searchable()->options(fn (array $arguments): array => $this->saranPengganti((int) ($arguments['id'] ?? 0))),
                TextInput::make('alasan')->label('Alasan')->required()->maxLength(200),
            ])
            ->action(fn (array $data, array $arguments) => $this->kerjakan(app(GantiPengawas::class), ['ujian_sesi_pengawas_id' => (int) $arguments['id'], ...Aksi::polos($data)]));
    }

    public function terapkan(): void
    {
        if ($this->pratinjau !== null && $this->terbuka()) {
            Aksi::jalankanAtauBeritahu(app(SusunPengawasOtomatis::class), ['ujian_event_id' => $this->event()->id, 'ulang' => $this->pratinjau['ulang']]);
        }

        $this->pratinjau = null;
    }

    public function batalPratinjau(): void
    {
        $this->pratinjau = null;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return Builder<UjianSesiPengawas>
     */
    private function tempat(array $arguments): Builder
    {
        return UjianSesiPengawas::query()->where('ujian_event_id', $this->event()->id)->whereDate('tanggal', (string) ($arguments['tanggal'] ?? ''))
            ->where('sesi_ke', (int) ($arguments['sesi'] ?? 0))->where('status', 'bertugas')->where('ujian_ruang_sesi_id', $arguments['rs'] ?? null);
    }

    /** @return array<int, string> */
    private function pilihanPegawai(): array
    {
        return Pegawai::query()->withoutGlobalScopes()->with('user')->whereIn('id', SusunPengawasOtomatis::calon($this->event()))->get()
            ->mapWithKeys(fn (Pegawai $p): array => [$p->id => $p->nama()])->sort()->all();
    }

    /** @return array<int, string> cadangan sesi itu lebih dulu, lalu pegawai lain berbeban terkecil */
    private function saranPengganti(int $id): array
    {
        $tugas = UjianSesiPengawas::query()->find($id);

        if ($tugas === null) {
            return [];
        }

        $sesi = UjianSesiPengawas::query()->where('ujian_event_id', $tugas->ujian_event_id)->whereDate('tanggal', $tugas->tanggal)->where('sesi_ke', $tugas->sesi_ke)->get();
        $cadangan = $sesi->whereNull('ujian_ruang_sesi_id')->where('status', 'bertugas')->pluck('pegawai_id')->all();
        $sibuk = $sesi->pluck('pegawai_id')->all();
        $beban = UjianSesiPengawas::query()->where('ujian_event_id', $tugas->ujian_event_id)->where('status', 'bertugas')
            ->selectRaw('pegawai_id, count(*) as n')->groupBy('pegawai_id')->pluck('n', 'pegawai_id');
        $semua = $this->pilihanPegawai();
        $hasil = [];

        foreach ($cadangan as $p) {
            $hasil[$p] = ($semua[$p] ?? "Pegawai #{$p}").' · cadangan sesi ini';
        }

        $lain = array_diff(array_keys($semua), $sibuk);
        usort($lain, fn (int $a, int $b): int => [(int) ($beban[$a] ?? 0), $semua[$a]] <=> [(int) ($beban[$b] ?? 0), $semua[$b]]);

        foreach ($lain as $p) {
            $hasil[$p] = $semua[$p].' · '.(int) ($beban[$p] ?? 0).' tugas';
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $event = $this->event();
        $ruangSesi = UjianRuangSesi::query()->where('ujian_event_id', $event->id)->with('ruang')->orderBy('tanggal')->orderBy('sesi_ke')->orderBy('ruang_id')->get();
        $tugas = UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->with('pegawai.user')->orderBy('id')->get();
        $calon = SusunPengawasOtomatis::calon($event);
        $aktif = $tugas->where('status', 'bertugas');
        $beban = $aktif->groupBy('pegawai_id')->map(fn ($g) => ['nama' => $g->first()->pegawai->nama(), 'ruang' => $g->whereNotNull('ujian_ruang_sesi_id')->count(),
            'cadangan' => $g->whereNull('ujian_ruang_sesi_id')->count()])->sortBy('nama');

        return [
            'event' => $event,
            'sesi' => $ruangSesi->groupBy(fn (UjianRuangSesi $r): string => $r->tanggal->toDateString().'|'.$r->sesi_ke),
            'tugas' => $tugas->groupBy(fn (UjianSesiPengawas $t): string => $t->ujian_ruang_sesi_id === null ? 'c|'.$t->tanggal->toDateString().'|'.$t->sesi_ke : 'r|'.$t->ujian_ruang_sesi_id),
            'perlu' => TataTulis::atur($event)['pengawas_per_ruang'],
            'beban' => $beban,
            'selisih' => PembagiPengawas::selisih($aktif->map(fn (UjianSesiPengawas $t): array => ['slot' => '', 'ruang' => $t->ujian_ruang_sesi_id, 'pegawai' => $t->pegawai_id])->values()->all(), $calon),
            'terbuka' => $this->terbuka(),
            'tanggal' => fn (string $t): string => Carbon::parse($t)->translatedFormat('l, d M'),
        ];
    }
}
