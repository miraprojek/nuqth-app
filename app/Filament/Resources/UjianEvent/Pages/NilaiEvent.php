<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Akademik\Nilai\CatatRemedial;
use App\Actions\Ujian\HitungAnalisisTulis;
use App\Actions\Ujian\ImporNilaiTulis;
use App\Actions\Ujian\KunciNilaiTulis;
use App\Actions\Ujian\SimpanNilaiTulis;
use App\Agent\ActionRunner;
use App\Enums\ModaUjian;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Models\Kelas;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;
use App\Queries\Ujian\LegerTulis;
use App\Queries\Ujian\StatistikTulis;
use App\Support\Ekspor\SelAman;
use App\Support\Ujian\AksesKoreksi;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Nilai ujian tulis (Tahap 12C-2, D-156): grid per jadwal (pola nqGridNilai), impor .xlsx, kunci, statistik +
 * remedial/pengayaan, analisis butir PG, dan leger per rombel. Korektor (ujian.koreksi) hanya melihat jadwalnya.
 */
class NilaiEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.nilai';

    protected static ?string $navigationLabel = 'Nilai';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    #[Url]
    public ?int $jadwal = null;

    #[Url]
    public string $tab = 'nilai';

    #[Url]
    public ?int $kelas = null;

    protected static function modaHalaman(): array
    {
        return [ModaUjian::Tulis, ModaUjian::Campuran];
    }

    public static function canAccess(array $parameters = []): bool
    {
        $event = $parameters['record'] ?? null;

        return (Aksi::bisa('ujian_event.view') || Aksi::bisa('ujian.koreksi'))
            && (! $event instanceof UjianEvent || in_array($event->moda_utama, static::modaHalaman(), true));
    }

    /** Korektor tanpa akses daftar event tetap boleh membuka halaman ini (jadwalnya disaring AksesKoreksi). */
    public static function authorizeResourceAccess(): void
    {
        abort_unless(Aksi::bisa('ujian_event.view') || Aksi::bisa('ujian.koreksi'), 403);
    }

    /** @return Collection<int, UjianTulisJadwal> */
    private function daftarJadwal(): Collection
    {
        $actor = Aksi::actor();

        return $this->event()->jadwalTulis()->with('mapel')->orderBy('mulai')->get()
            ->filter(fn (UjianTulisJadwal $j): bool => AksesKoreksi::boleh($actor, $j))->values();
    }

    private function terpilih(): ?UjianTulisJadwal
    {
        $semua = $this->daftarJadwal();

        return $semua->firstWhere('id', $this->jadwal) ?? $semua->first();
    }

    /**
     * Simpan sel grid (dipanggil nqGridNilai). Kunci sel = "{peserta}:n".
     *
     * @param  array<int, mixed>  $masukan
     * @return array{ok: bool, pesan: string|null, galat: array<string, string>, baris: array<never>}
     */
    #[Renderless]
    public function simpan(array $masukan): array
    {
        $jadwal = $this->terpilih();
        $nilai = [];

        foreach (array_slice($masukan, 0, 1000) as $e) {
            if (is_array($e) && is_numeric($e['santri_id'] ?? null)) {
                $a = $e['angka'] ?? null;
                $nilai[] = ['ujian_event_peserta_id' => (int) $e['santri_id'], 'nilai' => is_scalar($a) && $a !== '' ? str_replace(',', '.', (string) $a) : null];
            }
        }

        if ($jadwal === null || $nilai === []) {
            return ['ok' => true, 'pesan' => null, 'galat' => [], 'baris' => []];
        }

        try {
            $hasil = app(ActionRunner::class)->run(app(SimpanNilaiTulis::class), Aksi::actor(), ['ujian_tulis_jadwal_id' => $jadwal->id, 'nilai' => $nilai]);
        } catch (ValidationException $e) {
            $galat = [];
            $umum = null;

            foreach ($e->errors() as $kunci => $pesan) {
                if (preg_match('/^nilai\.(\d+)/', $kunci, $m) === 1 && isset($nilai[(int) $m[1]])) {
                    $galat[$nilai[(int) $m[1]]['ujian_event_peserta_id'].':n'] = $pesan[0];
                } else {
                    $umum ??= $pesan[0];
                }
            }

            return ['ok' => false, 'pesan' => $umum ?? 'Sebagian nilai tidak valid.', 'galat' => $galat, 'baris' => []];
        } catch (AuthorizationException $e) {
            return ['ok' => false, 'pesan' => $e->getMessage(), 'galat' => [], 'baris' => []];
        }

        return ['ok' => $hasil->isOk(), 'pesan' => $hasil->isOk() ? null : (string) $hasil->message, 'galat' => [], 'baris' => []];
    }

    protected function getHeaderActions(): array
    {
        $bolehTulis = fn (): bool => ($j = $this->terpilih()) !== null && $j->nilai_dikunci_pada === null;

        return [
            Action::make('templat')->label('Templat Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn (): bool => $this->terpilih() !== null)->action(fn () => $this->templat()),
            Action::make('impor')->label('Impor nilai')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')->visible($bolehTulis)
                ->modalDescription('Kolom wajib "No Peserta" dan "Nilai"; kolom "Jawaban" (mis. ABCDA… atau 1A 2C) dipakai analisis butir.')
                ->schema([FileUpload::make('berkas')->label('Berkas .xlsx')->required()->disk(ImporNilaiTulis::DISK)->directory(ImporNilaiTulis::SEMENTARA)
                    ->visibility('private')->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(5120)])
                ->action(function (array $data): void {
                    $berkas = (string) $data['berkas'];

                    try {
                        Aksi::modal(app(ImporNilaiTulis::class), ['ujian_tulis_jadwal_id' => $this->terpilih()?->id, 'berkas' => $berkas]);
                    } finally {
                        Storage::disk(ImporNilaiTulis::DISK)->delete($berkas);
                    }
                }),
            Action::make('analisis')->label('Analisis butir')->icon(Heroicon::OutlinedChartBar)->color('gray')
                ->visible(fn (): bool => $this->terpilih() !== null)
                ->action(fn () => Aksi::modal(app(HitungAnalisisTulis::class), ['ujian_tulis_jadwal_id' => $this->terpilih()?->id])),
            Action::make('kunci')->label('Kunci nilai')->icon(Heroicon::OutlinedLockClosed)->visible($bolehTulis)
                ->requiresConfirmation()->modalDescription('Nilai terkunci tidak bisa diubah lagi; membukanya butuh panitia dan alasan.')
                ->action(fn () => Aksi::modal(app(KunciNilaiTulis::class), ['ujian_tulis_jadwal_id' => $this->terpilih()?->id])),
            Action::make('bukaKunci')->label('Buka kunci')->icon(Heroicon::OutlinedLockOpen)->color('warning')
                ->visible(fn (): bool => $this->terpilih()?->nilai_dikunci_pada !== null && $this->terbuka())
                ->schema([Textarea::make('alasan')->label('Alasan')->required()->maxLength(300)])
                ->action(fn (array $data) => Aksi::modal(app(KunciNilaiTulis::class), ['ujian_tulis_jadwal_id' => $this->terpilih()?->id, 'buka' => true, 'alasan' => $data['alasan']])),
        ];
    }

    public function remedialAction(): Action
    {
        return Action::make('remedial')->label('Catat remedial')
            ->modalHeading(fn (array $arguments): string => 'Remedial: '.(UjianEventPeserta::query()->with('santri:id,nama')->find((int) ($arguments['id'] ?? 0))->santri->nama ?? ''))
            ->modalDescription('Dicatat ke nilai rapor mapel ini; nilai rapor = maks(awal, min(remedial, KKM)).')
            ->schema([
                TextInput::make('nilai_remedial')->label('Nilai remedial')->numeric()->required()->minValue(0)->maxValue(100),
                DatePicker::make('tanggal')->label('Tanggal')->required()->default(now()),
                TextInput::make('catatan')->label('Catatan')->maxLength(300),
            ])
            ->action(function (array $data, array $arguments): void {
                $p = UjianEventPeserta::query()->find((int) ($arguments['id'] ?? 0));
                $mk = $p === null ? null : $this->terpilih()?->kelas()->where('kelas_id', $p->kelas_id)->value('mapel_kelas_id');
                Aksi::modal(app(CatatRemedial::class), ['mapel_kelas_id' => $mk, 'semester' => $this->event()->semester->value, 'santri_id' => $p?->santri_id, ...Aksi::polos($data)]);
            });
    }

    private function templat(): BinaryFileResponse
    {
        $jadwal = $this->terpilih();
        abort_if($jadwal === null, 404);
        $path = storage_path('app/private/tmp/nilai-'.uniqid('', true).'.xlsx');
        File::ensureDirectoryExists(dirname($path));
        $w = new Writer;
        $w->openToFile($path);
        $w->addRow(Row::fromValuesWithStyle(['No Peserta', 'Nama', 'Kelas', 'Nilai', 'Jawaban'], (new Style)->withFontBold(true)));
        $hasil = UjianTulisHasil::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->get()->keyBy('ujian_event_peserta_id');

        foreach ($this->peserta($jadwal) as $p) {
            $h = $hasil[$p->id] ?? null;
            $jawab = $h?->jawaban_json === null ? '' : collect($h->jawaban_json)->map(fn (string $v, int|string $k): string => $k.$v)->implode(' ');
            $w->addRow(Row::fromValues(SelAman::baris([$p->no_peserta, $p->santri->nama, $p->kelas->nama, $h?->nilai === null ? '' : (float) $h->nilai, $jawab])));
        }

        $w->close();

        return response()->download($path, 'nilai-'.str($jadwal->mapel->nama)->slug().'-t'.$jadwal->tingkat.'.xlsx')->deleteFileAfterSend();
    }

    /** @return Collection<int, UjianEventPeserta> */
    private function peserta(UjianTulisJadwal $jadwal): Collection
    {
        return UjianEventPeserta::query()->where('ujian_event_id', $jadwal->ujian_event_id)
            ->whereIn('kelas_id', $jadwal->kelas()->select('kelas_id'))->with(['santri:id,nama', 'kelas:id,nama'])->orderBy('no_peserta')->get();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $jadwal = $this->terpilih();
        $kelasIds = $this->event()->jadwalTulis()->reorder()->join('ujian_tulis_jadwal_kelas as k', 'k.ujian_tulis_jadwal_id', '=', 'ujian_tulis_jadwal.id')->distinct()->pluck('k.kelas_id');
        $daftarKelas = Kelas::query()->withoutGlobalScopes()->whereIn('id', $kelasIds)->orderBy('nama')->get(['id', 'nama']);
        $kelas = $daftarKelas->firstWhere('id', $this->kelas) ?? $daftarKelas->first();

        return [
            'daftar' => $this->daftarJadwal(),
            'jadwalAktif' => $jadwal,
            'baris' => $jadwal === null ? collect() : $this->peserta($jadwal),
            'hasil' => $jadwal === null ? collect() : UjianTulisHasil::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->get()->keyBy('ujian_event_peserta_id'),
            'bolehTulis' => $jadwal !== null && $jadwal->nilai_dikunci_pada === null,
            'statistik' => $jadwal !== null && $this->tab === 'statistik' ? StatistikTulis::untuk($jadwal) : null,
            'bolehRemedial' => Aksi::bisa('nilai.remedial'),
            'daftarKelas' => $daftarKelas,
            'kelasAktif' => $kelas,
            'leger' => $this->tab === 'leger' && $kelas !== null && Aksi::bisa('ujian_event.view') ? LegerTulis::untuk($this->event(), $kelas->id) : null,
        ];
    }
}
