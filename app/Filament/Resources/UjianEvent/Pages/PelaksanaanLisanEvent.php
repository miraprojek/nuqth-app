<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Lisan\BukaMajelis;
use App\Actions\Lisan\FinalkanMajelis;
use App\Actions\Lisan\ImporRekapLisan;
use App\Actions\Lisan\KoreksiNilaiLisan;
use App\Actions\Lisan\PutarTokenLayar;
use App\Actions\Lisan\UbahGiliran;
use App\Actions\Ujian\ImporNilaiTulis;
use App\Enums\ModaUjian;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Support\Lisan\NilaiLisan;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;

/**
 * Pelaksanaan ujian lisan (Tahap 12C-2, D-158): pantau antrean semua majelis per hari, rekap nilai per majelis,
 * finalisasi/buka, impor rekap kertas, koreksi, dan tautan Layar Ruang Tunggu. Penilaian sendiri ada di Mode Penguji.
 */
class PelaksanaanLisanEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.pelaksanaan-lisan';

    protected static ?string $navigationLabel = 'Antrean & rekap lisan';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    #[Url]
    public ?string $tanggal = null;

    #[Url]
    public ?int $majelis = null;

    protected static function modaHalaman(): array
    {
        return [ModaUjian::Lisan, ModaUjian::Campuran];
    }

    protected static function izinHalaman(): string
    {
        return 'ujian_lisan.view';
    }

    private function kelola(): bool
    {
        return Aksi::bisa('ujian_lisan.kelola') && $this->terbuka('ujian_lisan.kelola');
    }

    private function terpilih(): ?UjianLisanMajelis
    {
        return $this->majelis === null ? null : UjianLisanMajelis::query()->where('ujian_event_id', $this->event()->id)->with(['pos', 'kelompok'])->find($this->majelis);
    }

    public function pilih(int $id): void
    {
        $this->majelis = $id;
    }

    public function ubah(int $giliran, string $aksi, ?string $kehadiran = null): void
    {
        Aksi::jalankanAtauBeritahu(app(UbahGiliran::class), array_filter(['ujian_lisan_giliran_id' => $giliran, 'aksi' => $aksi, 'kehadiran' => $kehadiran]));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('layar')->label(fn (): string => $this->event()->layar_token ? 'Layar ruang tunggu' : 'Buat layar ruang tunggu')
                ->icon(Heroicon::OutlinedTv)->color('gray')->visible(fn (): bool => $this->kelola())
                ->modalDescription(fn (): string => $this->event()->layar_token
                    ? 'Tautan aktif selama event berlangsung: '.route('layar.lisan', $this->event()->layar_token).' — memutar tautan membuat tautan lama mati.'
                    : 'Buat tautan publik untuk TV ruang tunggu. Layar hanya menampilkan kode pos, mata uji, kelompok, dan nomor giliran.')
                ->modalSubmitActionLabel(fn (): string => $this->event()->layar_token ? 'Putar tautan' : 'Buat tautan')
                ->extraModalFooterActions(fn (): array => $this->event()->layar_token ? [
                    Action::make('matikanLayar')->label('Matikan')->color('danger')->cancelParentActions()
                        ->action(fn () => $this->kerjakan(app(PutarTokenLayar::class), ['matikan' => true])),
                ] : [])
                ->action(fn () => $this->kerjakan(app(PutarTokenLayar::class))),
        ];
    }

    public function finalkanAction(): Action
    {
        return Action::make('finalkan')->label('Finalkan')->requiresConfirmation()
            ->modalDescription('Peserta yang belum tampil dicatat alpa; nilai majelis terkunci.')
            ->action(fn (array $arguments) => Aksi::modal(app(FinalkanMajelis::class), ['ujian_lisan_majelis_id' => (int) $arguments['id']]));
    }

    public function bukaAction(): Action
    {
        return Action::make('buka')->label('Buka kembali')->color('warning')
            ->schema([Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(300)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(BukaMajelis::class), ['ujian_lisan_majelis_id' => (int) $arguments['id'], 'alasan' => $data['alasan']]));
    }

    public function imporAction(): Action
    {
        return Action::make('impor')->label('Impor rekap kertas')
            ->modalDescription('Kolom "No Peserta" dan "Nilai" (skala template pos). Nilai tersimpan sebagai koreksi beralasan "Impor rekap".')
            ->schema([FileUpload::make('berkas')->label('Berkas .xlsx')->required()->disk(ImporNilaiTulis::DISK)->directory(ImporNilaiTulis::SEMENTARA)
                ->visibility('private')->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(5120)])
            ->action(function (array $data, array $arguments): void {
                try {
                    Aksi::modal(app(ImporRekapLisan::class), ['ujian_lisan_majelis_id' => (int) $arguments['id'], 'berkas' => (string) $data['berkas']]);
                } finally {
                    Storage::disk(ImporNilaiTulis::DISK)->delete((string) $data['berkas']);
                }
            });
    }

    public function koreksiAction(): Action
    {
        return Action::make('koreksi')->label('Koreksi nilai')
            ->schema([
                TextInput::make('koreksi')->label('Nilai skala (kosong = kembali ke hasil hitung)')->numeric()->step(0.1),
                Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(200),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(KoreksiNilaiLisan::class), [
                'ujian_lisan_giliran_id' => (int) $arguments['id'], 'koreksi' => $data['koreksi'] === '' ? null : $data['koreksi'], 'alasan' => $data['alasan'],
            ]));
    }

    protected function getViewData(): array
    {
        $event = $this->event();
        $hari = UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->reorder()->distinct()->orderBy('tanggal')->pluck('tanggal')
            ->map(fn ($t): string => Carbon::parse($t)->toDateString())->unique()->values();
        $tanggal = $this->tanggal !== null && $hari->contains($this->tanggal) ? $this->tanggal
            : ($hari->first(fn (string $h): bool => $h >= Carbon::today()->toDateString()) ?? $hari->last());
        $majelis = $tanggal === null ? collect() : UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->whereDate('tanggal', $tanggal)
            ->with(['pos.mapel:id,nama', 'kelompok:id,nama'])->withCount([
                'giliran', 'giliran as selesai_count' => fn ($q) => $q->where('status', 'selesai'),
                'giliran as jalan_count' => fn ($q) => $q->whereIn('status', ['dipanggil', 'berlangsung']),
            ])->withAvg('giliran', 'nilai')->orderBy('mulai')->get();
        $pilih = $this->terpilih();
        $rekap = $pilih === null ? collect() : UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $pilih->id)
            ->with(['peserta.santri:id,nama', 'peserta.kelas:id,nama', 'nilaiAspek'])->orderBy('posisi')->get();

        return [
            'hari' => $hari, 'tanggal' => $tanggal, 'daftar' => $majelis, 'pilih' => $pilih, 'rekap' => $rekap, 'kelola' => $this->kelola(),
            'predikat' => fn (UjianLisanGiliran $g): ?string => NilaiLisan::predikat($g->nilai === null ? null : (float) $g->nilai / 10, $pilih?->pos->template_json['predikat'] ?? []),
            'layar' => $event->layar_token ? route('layar.lisan', $event->layar_token) : null,
        ];
    }
}
