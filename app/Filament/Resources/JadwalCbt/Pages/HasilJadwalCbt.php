<?php

namespace App\Filament\Resources\JadwalCbt\Pages;

use App\Actions\Action as ActionBisnis;
use App\Actions\Akademik\Ujian\KirimNilaiUjian;
use App\Actions\Cbt\HitungAnalisisButir;
use App\Actions\Cbt\KoreksiEsai;
use App\Actions\Cbt\MintaSaranAi;
use App\Actions\Cbt\NolkanEsaiKosong;
use App\Actions\Cbt\PublikasikanNilai;
use App\Actions\Cbt\TerimaSaran;
use App\Agent\ActionResult;
use App\Enums\JenisSoal;
use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use App\Filament\Support\Aksi;
use App\Integrations\Ai\AiGateway;
use App\Models\Jawaban;
use App\Models\Kelas;
use App\Models\Soal;
use App\Models\Ujian;
use App\Queries\Cbt\RekapNilaiCbt;
use App\Support\Akademik\AksesNilai;
use App\Support\Cbt\AksesHasil;
use App\Support\Cbt\HtmlSoal;
use App\Support\Cbt\SkorCbt;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/** Hasil satu jadwal CBT: rekap nilai, koreksi esai dengan saran skor, dan analisis butir (Tahap 12C-1). */
class HasilJadwalCbt extends Page
{
    use InteractsWithRecord, WithPagination;

    protected static string $resource = JadwalCbtResource::class;

    protected string $view = 'filament.pages.ujian.hasil-jadwal';

    #[Url]
    public string $tab = 'nilai';

    /** Esai yang sedang dikoreksi; 0 = esai pertama yang masih menunggu. */
    #[Url(as: 'soal')]
    public int $soalId = 0;

    public bool $semua = false;

    /** @var array<int, string|float|int|null> isian skor per jawaban */
    public array $skor = [];

    /** @var array<int, string|null> */
    public array $umpan = [];

    /** Saran AI sedang diproses antrean: segarkan berkala. */
    public bool $menungguAi = false;

    /** @var array<int, array{soal: Soal, total: int, tunggu: int}>|null */
    private ?array $esai = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(AksesHasil::boleh(Aksi::actor(), $this->ujian()), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Hasil: '.$this->ujian()->judul;
    }

    public function getSubheading(): string
    {
        return $this->ujian()->mapel->nama.' · '.($this->ujian()->event->nama ?? 'Jadwal mandiri');
    }

    private function ujian(): Ujian
    {
        /** @var Ujian $u */
        $u = $this->getRecord();

        return $u;
    }

    /** @param  array<string, mixed>  $input */
    private function kerjakan(ActionBisnis $action, array $input = []): ?ActionResult
    {
        $hasil = Aksi::jalankanAtauBeritahu($action, ['ujian_id' => $this->ujian()->id, ...$input]);
        $this->ujian()->refresh();
        $this->esai = null;

        return $hasil;
    }

    protected function getHeaderActions(): array
    {
        $koreksi = fn (): bool => Aksi::bisa('ujian.koreksi');
        $format = fn (): Radio => Radio::make('format')->label('Format')->options(['pdf' => 'PDF', 'xlsx' => 'Excel'])->default('pdf')->inline()->required();

        return [
            Action::make('publikasikan')->label(fn (): string => $this->ujian()->tampilkan_nilai ? 'Sembunyikan nilai' : 'Publikasikan nilai')
                ->icon(fn (): Heroicon => $this->ujian()->tampilkan_nilai ? Heroicon::OutlinedEyeSlash : Heroicon::OutlinedMegaphone)
                ->visible($koreksi)->requiresConfirmation()
                ->modalDescription(fn (): string => $this->ujian()->tampilkan_nilai ? 'Peserta tidak lagi melihat nilainya.' : 'Peserta langsung melihat nilai akhirnya. Yang uraiannya belum dikoreksi tetap melihat "menunggu koreksi".')
                ->action(fn () => $this->kerjakan(app(PublikasikanNilai::class), ['tampil' => ! $this->ujian()->tampilkan_nilai])),
            ActionGroup::make([
                Action::make('rekap')->label('Rekap nilai')->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->schema([Select::make('kelas')->label('Rombel')->placeholder('Semua rombel')->options(fn (): array => $this->pilihanKelas()), $format()])
                    ->action(fn (array $data) => $this->unduh('filament.admin.akademik.rekap-cbt', $data)),
                Action::make('leger')->label('Leger rombel')->icon(Heroicon::OutlinedTableCells)->visible(fn (): bool => $this->pilihanKelas(true) !== [])
                    ->modalDescription(fn (): string => $this->ujian()->ujian_event_id !== null ? 'Semua CBT rombel itu di event yang sama.' : 'Semua CBT mandiri rombel itu di semester yang sama.')
                    ->schema([Select::make('kelas')->label('Rombel')->required()->options(fn (): array => $this->pilihanKelas(true)), $format()])
                    ->action(fn (array $data) => $this->unduh('filament.admin.akademik.leger-cbt', $data)),
            ])->label('Unduh')->icon(Heroicon::OutlinedArrowDownTray)->button()->color('gray'),
            Action::make('kirim')->label('Kirim ke lembar nilai')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
                ->visible(fn (): bool => $this->ujian()->komponen_nilai_id !== null && $koreksi() && Aksi::bisa('nilai.input'))->requiresConfirmation()
                ->modalDescription('Nilai semua peserta yang sudah selesai masuk ke komponen nilai jadwal ini. Setelah terkirim, koreksi tidak bisa diubah lagi.')
                ->action(fn () => $this->kerjakan(app(KirimNilaiUjian::class))),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function unduh(string $rute, array $data): void
    {
        $url = route($rute, ['ujian' => $this->ujian()->id, ...array_filter(Aksi::polos($data))]);
        $this->js('window.open('.json_encode($url, JSON_THROW_ON_ERROR).', "_blank")');
    }

    /** @return array<int, string> rombel peserta; $leger = hanya yang legernya boleh dibuka pengguna ini */
    private function pilihanKelas(bool $leger = false): array
    {
        $actor = Aksi::actor();

        return Kelas::query()->withoutGlobalScopes()->whereIn('id', $this->ujian()->peserta()->select('kelas_id'))->orderBy('nama')->get()
            ->filter(fn (Kelas $k): bool => ! $leger || AksesNilai::bolehKelas($actor, $k))->pluck('nama', 'id')->all();
    }

    public function pilihTab(string $tab): void
    {
        $this->tab = $tab;
    }

    public function pilihSoal(int $id): void
    {
        $this->soalId = $id;
        $this->reset('skor', 'umpan');
        $this->resetPage('jawaban');
    }

    public function updatedSemua(): void
    {
        $this->resetPage('jawaban');
    }

    public function simpan(int $jawabanId): void
    {
        $skor = $this->skor[$jawabanId] ?? null;

        try {
            $hasil = Aksi::jalankan(app(KoreksiEsai::class), [
                'jawaban_id' => $jawabanId,
                'skor' => is_string($skor) ? str_replace(',', '.', trim($skor)) : $skor,
                ...(array_key_exists($jawabanId, $this->umpan) ? ['umpan_balik' => $this->umpan[$jawabanId]] : []),
            ]);
        } catch (ValidationException $e) {
            $this->addError("skor.{$jawabanId}", (string) collect($e->errors())->flatten()->first());

            return;
        }

        if ($hasil->isOk()) {
            unset($this->skor[$jawabanId], $this->umpan[$jawabanId]);
            $this->resetErrorBag("skor.{$jawabanId}");
        }
    }

    /** Null = semua saran pada soal yang sedang dibuka. */
    public function terima(?int $jawabanId = null): void
    {
        $this->kerjakan(app(TerimaSaran::class), $jawabanId === null ? ['soal_id' => $this->soalAktif()?->id] : ['jawaban_id' => $jawabanId]);
    }

    public function nolkan(): void
    {
        $this->kerjakan(app(NolkanEsaiKosong::class));
    }

    public function mintaAi(): void
    {
        $this->menungguAi = $this->kerjakan(app(MintaSaranAi::class), ['soal_id' => $this->soalAktif()?->id])?->isOk() ?? false;
    }

    public function hitungAnalisis(): void
    {
        $this->kerjakan(app(HitungAnalisisButir::class));
    }

    /** @return array<int, array{soal: Soal, total: int, tunggu: int}> esai jadwal ini beserta jumlah yang menunggu */
    private function esai(): array
    {
        if ($this->esai !== null) {
            return $this->esai;
        }

        $hitung = Jawaban::query()->toBase()->join('ujian_peserta', 'ujian_peserta.id', '=', 'jawaban.ujian_peserta_id')->join('soal', 'soal.id', '=', 'jawaban.soal_id')
            ->where('ujian_peserta.ujian_id', $this->ujian()->id)->whereNotNull('jawaban.skor_maks')->where('soal.jenis', JenisSoal::Esai->value)
            ->groupBy('jawaban.soal_id')->selectRaw('jawaban.soal_id, count(*) as total, sum(jawaban.skor is null) as tunggu')->get()->keyBy('soal_id');

        return $this->esai = Soal::query()->withoutGlobalScopes()->whereIn('id', $hitung->keys())->orderBy('nomor')->get()
            ->mapWithKeys(fn (Soal $s): array => [$s->id => ['soal' => $s, 'total' => (int) $hitung[$s->id]->total, 'tunggu' => (int) $hitung[$s->id]->tunggu]])->all();
    }

    private function soalAktif(): ?Soal
    {
        $esai = $this->esai();

        return ($esai[$this->soalId] ?? collect($esai)->firstWhere('tunggu', '>', 0) ?? collect($esai)->first())['soal'] ?? null;
    }

    /** @return array<string, mixed> */
    private function dataKoreksi(): array
    {
        $soal = $this->soalAktif();

        if ($soal === null) {
            return ['soalAktif' => null];
        }

        $kueri = Jawaban::query()->where('soal_id', $soal->id)->whereNotNull('skor_maks')->whereHas('peserta', fn ($q) => $q->where('ujian_id', $this->ujian()->id));

        return [
            'esai' => $this->esai(),
            'soalAktif' => $soal,
            'jawaban' => (clone $kueri)->with(['peserta.santri', 'peserta.kelas', 'peserta.pesertaEvent'])->when(! $this->semua, fn ($q) => $q->whereNull('skor'))->orderBy('id')->paginate(10, pageName: 'jawaban'),
            'adaSaran' => (clone $kueri)->whereNull('skor')->whereNotNull('skor_saran')->exists(),
            'aiAktif' => app(AiGateway::class)->fiturAktif('esai'),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $ujian = $this->ujian()->loadMissing(['mapel', 'event']);
        $n = $ujian->peserta()->toBase()->selectRaw("count(*) as total, sum(status in ('selesai', 'dikick')) as selesai, sum(perlu_koreksi) as tunggu, avg(nilai) as rata, sum(nilai >= ?) as tuntas, count(nilai) as dinilai, count(dikirim_ke_nilai_pada) as terkirim", [$ujian->mapel->kkm])->first();

        return [
            'ujian' => $ujian,
            'tampil' => SkorCbt::tampil(...),
            'ringkas' => ['rata' => $n?->rata, ...array_map(intval(...), ['total' => $n?->total, 'selesai' => $n?->selesai, 'tunggu' => $n?->tunggu, 'tuntas' => $n?->tuntas, 'dinilai' => $n?->dinilai, 'terkirim' => $n?->terkirim])],
            'bisaKoreksi' => Aksi::bisa('ujian.koreksi'),
            ...match ($this->tab) {
                'koreksi' => $this->dataKoreksi(),
                'analisis' => ['analisis' => $ujian->analisis, 'pertanyaan' => $this->pertanyaan($ujian)],
                default => ['rekap' => app(RekapNilaiCbt::class)->untuk($ujian)],
            },
        ];
    }

    /** @return array<int, string> teks soal untuk cuplikan di tabel analisis */
    private function pertanyaan(Ujian $ujian): array
    {
        return Soal::query()->withoutGlobalScopes()->whereIn('id', array_column($ujian->analisis['butir'] ?? [], 'soal_id'))->pluck('pertanyaan', 'id')
            ->map(fn (string $h): string => HtmlSoal::keTeks($h))->all();
    }
}
