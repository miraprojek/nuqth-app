<?php

namespace App\Filament\Pages;

use App\Actions\Akademik\Nilai\BukaKunciNilai;
use App\Actions\Akademik\Nilai\FinalkanNilai;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Agent\ActionRunner;
use App\Enums\Semester;
use App\Enums\TipeRombel;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\MapelKelas;
use App\Models\User;
use App\Queries\Akademik\LembarNilai;
use App\Support\Akademik\AksesNilai;
use App\Support\Akademik\KonteksRombel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Input nilai per kelas-mapel seperti lembar kerja (SPEC §6.3, §15A — Zona Operasional).
 * Navigasi keyboard (Tab/Enter/panah), simpan otomatis per sel tanpa render ulang (fokus tetap),
 * nilai akhir & ketuntasan dihitung ulang server lalu diperbarui di tempat.
 */
class InputNilai extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Input Nilai';

    protected static ?string $title = 'Input Nilai';

    protected static ?string $slug = 'input-nilai';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.akademik.input-nilai';

    #[Url(as: 'mk')]
    public ?int $mapelKelasId = null;

    #[Url(as: 'smt')]
    public ?int $semester = null;

    /** Jalur rombel; bawaan mengikuti rumpun yang diampu guru (D-136). */
    #[Url]
    public ?string $jalur = null;

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return $u !== null && ($u->can('nilai.input') || $u->can('nilai.view'));
    }

    public function mount(): void
    {
        $user = auth()->user();
        $this->jalur ??= $user instanceof User && $this->mapelKelasId === null ? KonteksRombel::tipeBawaan($user)?->value : null;
        $this->semester ??= $this->mk()?->kelas?->tahunAjaran?->semester_aktif->value ?? Semester::Ganjil->value;
    }

    public function updatedJalur(): void
    {
        if (($tipe = TipeRombel::tryFrom((string) $this->jalur)) !== null && $this->mk()?->kelas->tipe_rombel !== $tipe) {
            $this->mapelKelasId = null;
        }
    }

    public function updatedMapelKelasId(): void
    {
        $this->semester = $this->mk()?->kelas?->tahunAjaran?->semester_aktif->value ?? $this->semester;
    }

    /**
     * Simpan sel yang berubah (dipanggil Alpine). Tanpa render ulang; hasil hitung dikembalikan.
     *
     * @param  array<int, mixed>  $masukan  isian dari peramban (tidak dipercaya; divalidasi Action)
     * @return array{ok: bool, pesan: string|null, galat: array<string, string>, baris: array<int, array{akhir: string, rapor: string, status: string}>}
     */
    #[Renderless]
    public function simpan(array $masukan): array
    {
        $entri = [];

        foreach (array_slice($masukan, 0, SimpanNilai::MAKS_ENTRI) as $e) {
            if (! is_array($e)) {
                continue;
            }

            $angka = $e['angka'] ?? null;
            $entri[] = [
                'santri_id' => is_numeric($e['santri_id'] ?? null) ? (int) $e['santri_id'] : 0,
                'komponen_nilai_id' => is_numeric($e['komponen_nilai_id'] ?? null) ? (int) $e['komponen_nilai_id'] : 0,
                'angka' => is_scalar($angka) && $angka !== '' ? str_replace(',', '.', (string) $angka) : null,
            ];
        }

        if ($entri === [] || $this->mapelKelasId === null) {
            return ['ok' => true, 'pesan' => null, 'galat' => [], 'baris' => []];
        }

        try {
            $hasil = app(ActionRunner::class)->run(app(SimpanNilai::class), Aksi::actor(), [
                'mapel_kelas_id' => $this->mapelKelasId,
                'semester' => $this->semester,
                'entri' => $entri,
            ]);
        } catch (ValidationException $e) {
            $galat = [];
            $umum = null;

            foreach ($e->errors() as $kunci => $pesan) {
                if (preg_match('/^entri\.(\d+)\./', $kunci, $m) === 1 && isset($entri[(int) $m[1]])) {
                    $x = $entri[(int) $m[1]];
                    $galat[$x['santri_id'].':'.$x['komponen_nilai_id']] = $pesan[0];
                } else {
                    $umum ??= $pesan[0];
                }
            }

            return ['ok' => false, 'pesan' => $umum ?? 'Sebagian nilai tidak valid.', 'galat' => $galat, 'baris' => []];
        } catch (AuthorizationException $e) {
            return ['ok' => false, 'pesan' => $e->getMessage(), 'galat' => [], 'baris' => []];
        }

        if (! $hasil->isOk()) {
            return ['ok' => false, 'pesan' => (string) $hasil->message, 'galat' => [], 'baris' => []];
        }

        return ['ok' => true, 'pesan' => null, 'galat' => [], 'baris' => $this->ringkasBaris()];
    }

    /** @return array<int, array{akhir: string, rapor: string, status: string}> */
    private function ringkasBaris(): array
    {
        $mk = $this->mk();

        if ($mk === null) {
            return [];
        }

        $hasil = [];

        foreach (app(LembarNilai::class)->untuk($mk, $this->semesterEnum())['baris'] as $b) {
            $hasil[$b['santri_id']] = [
                'akhir' => self::angka($b['akhir']),
                'rapor' => self::angka($b['rapor']),
                'status' => self::status($b),
            ];
        }

        return $hasil;
    }

    /** @param  array{lengkap: bool, tuntas: bool|null, rapor: float|null}  $b */
    public static function status(array $b): string
    {
        return match (true) {
            $b['rapor'] === null => 'kosong',
            ! $b['lengkap'] => 'sebagian',
            $b['tuntas'] === true => 'tuntas',
            default => 'belum',
        };
    }

    public static function angka(?float $n): string
    {
        return $n === null ? '' : number_format($n, 2, ',', '.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('finalkan')
                ->label('Finalkan nilai')
                ->icon(Heroicon::OutlinedLockClosed)
                ->visible(fn (): bool => $this->mk() !== null && ! $this->final() && (auth()->user()?->can('nilai.finalkan') ?? false))
                ->requiresConfirmation()
                ->modalHeading('Finalkan nilai?')
                ->modalDescription('Semua sel harus terisi. Setelah final, bobot & KKM dibekukan dan nilai terkunci; membuka kunci perlu izin kurikulum dan alasan.')
                ->action(function (): void {
                    $this->jalankanAksi(FinalkanNilai::class, []);
                }),
            Action::make('bukaKunci')
                ->label('Buka kunci')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('gray')
                ->visible(fn (): bool => $this->final() && (auth()->user()?->can('nilai.buka_kunci') ?? false))
                ->schema([
                    Textarea::make('alasan')->label('Alasan membuka kunci')->required()->minLength(10)->maxLength(500)
                        ->helperText('Tercatat di audit. Rapor kelas yang sudah final kembali menjadi draf.'),
                ])
                ->action(function (array $data): void {
                    $this->jalankanAksi(BukaKunciNilai::class, ['alasan' => $data['alasan']]);
                }),
            Action::make('remedial')
                ->label('Ketuntasan & Remedial')
                ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                ->color('gray')
                ->visible(fn (): bool => $this->mk() !== null)
                ->url(fn (): string => KetuntasanRemedial::getUrl(['mk' => $this->mapelKelasId, 'smt' => $this->semester])),
        ];
    }

    /**
     * @param  class-string<\App\Actions\Action>  $kelas
     * @param  array<string, mixed>  $tambahan
     */
    private function jalankanAksi(string $kelas, array $tambahan): void
    {
        try {
            $hasil = Aksi::jalankan(app($kelas), ['mapel_kelas_id' => $this->mapelKelasId, 'semester' => $this->semester, ...$tambahan]);
        } catch (ValidationException $e) {
            Aksi::beritahuGagal((string) collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException $e) {
            Aksi::beritahuGagal($e->getMessage());

            return;
        }

        if ($hasil->isOk()) {
            Notification::make()->title((string) ($hasil->message ?? 'Berhasil.'))->success()->send();
        }
    }

    private function mk(): ?MapelKelas
    {
        if ($this->mapelKelasId === null) {
            return null;
        }

        $mk = MapelKelas::query()->with(['kelas.tahunAjaran', 'mapel'])->find($this->mapelKelasId);

        return $mk !== null && AksesNilai::bolehMapelKelas(Aksi::actor(), $mk) ? $mk : null;
    }

    private function semesterEnum(): Semester
    {
        return Semester::tryFrom((int) $this->semester) ?? Semester::Ganjil;
    }

    private function final(): bool
    {
        $mk = $this->mk();

        return $mk !== null && app(LembarNilai::class)->untuk($mk, $this->semesterEnum())['final'];
    }

    /** @return array<string, array<int, string>> kelas => [mapel_kelas_id => mapel] */
    public static function pilihan(?TipeRombel $tipe = null): array
    {
        $ids = AksesNilai::mapelKelasIds(Aksi::actor());

        $q = MapelKelas::query()
            ->with(['kelas', 'mapel'])
            ->whereHas('kelas', fn ($k) => $k->when($tipe !== null, fn ($q) => $q->where('tipe_rombel', $tipe->value))
                ->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true)));

        if ($ids !== null) {
            $q->whereIn('id', $ids === [] ? [0] : $ids);
        }

        $hasil = [];

        foreach ($q->get()->sortBy(fn (MapelKelas $m): string => $m->kelas->nama.'|'.$m->mapel->nama) as $m) {
            $hasil[$m->kelas->nama][$m->id] = $m->mapel->nama;
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $mk = $this->mk();
        $lembar = $mk === null ? null : app(LembarNilai::class)->untuk($mk, $this->semesterEnum());
        $bolehTulis = $lembar !== null && ! $lembar['final'] && (auth()->user()?->can('nilai.input') ?? false)
            && ! $mk->kelas->tahunAjaran->isDitutup();

        return [
            'pilihan' => self::pilihan(TipeRombel::tryFrom((string) $this->jalur)),
            'konteks' => $mk === null ? null : KonteksRombel::untukKelas($mk->kelas),
            'lembar' => $lembar,
            'bolehTulis' => $bolehTulis,
            'semesterPilihan' => collect(Semester::cases())->mapWithKeys(fn (Semester $s): array => [$s->value => $s->getLabel()])->all(),
        ];
    }
}
