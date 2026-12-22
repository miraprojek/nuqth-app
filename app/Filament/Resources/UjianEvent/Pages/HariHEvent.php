<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\CatatInsiden;
use App\Actions\Ujian\JadwalkanSusulan;
use App\Enums\JenisInsiden;
use App\Enums\ModaUjian;
use App\Enums\TingkatInsiden;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use App\Models\Ruang;
use App\Models\UjianAmplop;
use App\Models\UjianInsiden;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTulisHasil;
use App\Queries\Ujian\RosterRuang;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Livewire\Attributes\Url as UrlLivewire;

/**
 * Command Center hari-H ujian tulis (Tahap 12C-2, D-155): ubin per ruang-sesi (hadir, pengawas, amplop, berita
 * acara, insiden) yang diperbarui berkala, plus susulan dan tindak lanjut insiden.
 */
class HariHEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.hari-h';

    protected static ?string $navigationLabel = 'Hari-H';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    #[UrlLivewire]
    public ?string $tanggal = null;

    protected static function modaHalaman(): array
    {
        return [ModaUjian::Tulis, ModaUjian::Campuran];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('insiden')->label('Catat insiden')->icon(Heroicon::OutlinedExclamationTriangle)->color('gray')->visible(fn (): bool => $this->terbuka())
                ->schema($this->formInsiden())
                ->action(fn (array $data) => $this->kerjakan(app(CatatInsiden::class), Aksi::polos($data))),
        ];
    }

    public function susulanAction(): Action
    {
        return Action::make('susulan')->modalHeading('Jadwalkan ujian susulan')->visible(fn (): bool => $this->terbuka())
            ->fillForm(fn (array $arguments): array => ($h = UjianTulisHasil::query()->find($arguments['id'] ?? 0)) === null ? [] : [
                'mulai' => $h->susulan_mulai?->toDateTimeString(), 'selesai' => $h->susulan_selesai?->toDateTimeString(),
                'ruang_id' => $h->susulan_ruang_id, 'pegawai_id' => $h->susulan_pegawai_id,
            ])
            ->schema([
                DateTimePicker::make('mulai')->label('Mulai')->required()->seconds(false),
                DateTimePicker::make('selesai')->label('Selesai')->required()->seconds(false)->after('mulai'),
                Select::make('ruang_id')->label('Ruang')->required()->searchable()->options(fn (): array => Ruang::query()->orderBy('nama')->pluck('nama', 'id')->all()),
                Select::make('pegawai_id')->label('Pengawas')->searchable()->options(fn (): array => Pilihan::pegawai(false)),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(JadwalkanSusulan::class), ['ujian_tulis_hasil_id' => (int) $arguments['id'], 'status' => 'dijadwalkan', ...Aksi::polos($data)]));
    }

    public function statusSusulan(int $id, string $status): void
    {
        if ($this->terbuka() && in_array($status, ['selesai', 'batal'], true)) {
            Aksi::jalankanAtauBeritahu(app(JadwalkanSusulan::class), ['ujian_tulis_hasil_id' => $id, 'status' => $status]);
        }
    }

    public function tindakAction(): Action
    {
        return Action::make('tindak')->modalHeading('Tindak lanjut insiden')->visible(fn (): bool => $this->terbuka())
            ->fillForm(fn (array $arguments): array => UjianInsiden::query()->find($arguments['id'] ?? 0)?->only(['tindakan', 'selesai']) ?? [])
            ->schema([
                Textarea::make('tindakan')->label('Tindakan')->rows(3)->maxLength(500)->required(),
                Toggle::make('selesai')->label('Selesai ditangani'),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(CatatInsiden::class), ['id' => (int) $arguments['id'], ...Aksi::polos($data)]));
    }

    /** @return array<int, Component> */
    private function formInsiden(): array
    {
        return [
            Select::make('ujian_ruang_sesi_id')->label('Ruang-sesi')->searchable()->options(fn (): array => UjianRuangSesi::query()->where('ujian_event_id', $this->event()->id)
                ->with('ruang')->orderBy('mulai')->get()->mapWithKeys(fn (UjianRuangSesi $r): array => [$r->id => $r->ruang->nama.' · '.$r->mulai->translatedFormat('D d M H.i')])->all()),
            Select::make('jenis')->label('Jenis')->options(JenisInsiden::class)->required(),
            Select::make('tingkat')->label('Tingkat')->options(TingkatInsiden::class)->required(),
            Textarea::make('kronologi')->label('Kronologi')->rows(3)->required()->minLength(5)->maxLength(1000),
            Textarea::make('tindakan')->label('Tindakan')->rows(2)->maxLength(500),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $event = $this->event();
        $semua = UjianRuangSesi::query()->where('ujian_event_id', $event->id)->orderBy('mulai')->get();
        $tanggalAda = $semua->map(fn (UjianRuangSesi $r): string => $r->tanggal->toDateString())->unique()->values();
        $pilih = $this->tanggal !== null && $tanggalAda->contains($this->tanggal) ? $this->tanggal
            : ($tanggalAda->first(fn (string $t): bool => $t >= Carbon::today()->toDateString()) ?? $tanggalAda->last());
        $rs = UjianRuangSesi::query()->where('ujian_event_id', $event->id)->when($pilih, fn ($q) => $q->whereDate('tanggal', $pilih))
            ->with(['ruang', 'pengawas' => fn ($q) => $q->where('status', 'bertugas')->with('pegawai.user')])->withCount(['insiden' => fn ($q) => $q->where('selesai', false)])
            ->orderBy('sesi_ke')->orderBy('ruang_id')->get();
        $amplop = UjianAmplop::query()->whereIn('ujian_ruang_sesi_id', $rs->modelKeys())->get()->groupBy('ujian_ruang_sesi_id');
        $ubin = $rs->map(fn (UjianRuangSesi $r): array => [
            'rs' => $r,
            'rekap' => RosterRuang::rekap($r),
            'amplop' => $amplop[$r->id] ?? collect(),
            'ttd' => $r->ttd_path ? URL::temporarySignedRoute('filament.admin.ujian.ttd', now()->addMinutes(10), ['ruangSesi' => $r->id]) : null,
        ]);
        $cadangan = UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->whereNull('ujian_ruang_sesi_id')->where('status', 'bertugas')
            ->when($pilih, fn ($q) => $q->whereDate('tanggal', $pilih))->with('pegawai.user')->get()->groupBy('sesi_ke');

        return [
            'tanggalAda' => $tanggalAda,
            'pilih' => $pilih,
            'sesi' => $ubin->groupBy(fn (array $u): int => $u['rs']->sesi_ke),
            'cadangan' => $cadangan,
            'total' => [
                'peserta' => $ubin->sum(fn ($u) => $u['rekap']['total']),
                'hadir' => $ubin->sum(fn ($u) => $u['rekap']['hadir'] + $u['rekap']['terlambat']),
                'pengawas' => $rs->sum(fn ($r) => $r->pengawas->count()),
                'pengawasHadir' => $rs->sum(fn ($r) => $r->pengawas->whereNotNull('hadir_pada')->count()),
                'ba' => $rs->whereNotNull('ba_final_pada')->count(),
                'ruang' => $rs->count(),
            ],
            'susulan' => UjianTulisHasil::query()->whereHas('jadwal', fn ($q) => $q->where('ujian_event_id', $event->id))->where(fn ($q) => $q->whereIn('kehadiran', ['izin', 'sakit', 'alpa'])->orWhereNotNull('susulan_status'))
                ->with(['jadwal.mapel', 'peserta.santri:id,nama', 'peserta.kelas:id,nama', 'susulanRuang'])->get()->sortBy(fn ($h) => $h->jadwal->mulai)->values(),
            'insiden' => UjianInsiden::query()->where('ujian_event_id', $event->id)->with(['ruangSesi.ruang', 'peserta.santri:id,nama'])->latest('pada')->limit(30)->get(),
            'terbuka' => $this->terbuka(),
        ];
    }
}
