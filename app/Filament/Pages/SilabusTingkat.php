<?php

namespace App\Filament\Pages;

use App\Actions\Kurikulum\AturPemetaanSilabus;
use App\Enums\JalurKurikulum;
use App\Enums\ProgramTmi;
use App\Enums\RumpunMapel;
use App\Enums\Semester;
use App\Filament\Resources\Silabus\SilabusResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Mapel;
use App\Models\Silabus;
use App\Models\SilabusButir;
use App\Models\SilabusPemetaan;
use App\Models\TahunAjaran;
use App\Queries\Kurikulum\PetaSilabus;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Silabus menurut tingkat & semester (Tahap 12B, D-140): materi yang benar-benar dipakai tiap kelas, termasuk
 * kelas intensif yang meminjam materi kelas biasa (6 Int Sem 1 → Kelas V, Sem 2 → Kelas VI).
 */
class SilabusTingkat extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Silabus';

    protected static ?string $title = 'Silabus per Tingkat';

    protected static ?string $slug = 'kurikulum/silabus-tingkat';

    protected static ?int $navigationSort = 13;

    protected string $view = 'filament.pages.kurikulum.silabus-tingkat';

    #[Url]
    public string $jalur = 'biasa';

    #[Url]
    public int $tingkat = 1;

    #[Url]
    public int $semester = 1;

    #[Url]
    public ?int $mapel = null;

    #[Url]
    public ?string $ta = null;

    public static function canAccess(): bool
    {
        return Aksi::bisa('silabus.view');
    }

    public function mount(): void
    {
        $this->ta ??= self::tahunAktif();
        $this->rapikan();
    }

    public function updated(): void
    {
        $this->rapikan();
    }

    public function pilihSemester(int $semester): void
    {
        $this->semester = $semester === 2 ? 2 : 1;
    }

    public static function tahunAktif(): ?string
    {
        $ta = TahunAjaran::query()->withoutGlobalScopes()->where('is_aktif', true)->orderByDesc('mulai')->first();

        return $ta?->nama;
    }

    /** @return array<string, string> */
    public static function pilihanTahun(): array
    {
        return TahunAjaran::query()->withoutGlobalScopes()->orderByDesc('nama')->pluck('nama', 'nama')->all();
    }

    /** Nilai dari URL dirapikan ke pilihan yang sah. */
    private function rapikan(): void
    {
        $this->jalur = $this->jalurEnum()->value;
        $this->semester = $this->semester === 2 ? 2 : 1;
        $tingkat = array_keys($this->pilihanTingkat());

        if (! in_array($this->tingkat, $tingkat, true)) {
            $this->tingkat = $tingkat[0];
        }
    }

    private function jalurEnum(): JalurKurikulum
    {
        return JalurKurikulum::tryFrom($this->jalur) ?? JalurKurikulum::Biasa;
    }

    /** @return non-empty-array<int, string> */
    private function pilihanTingkat(): array
    {
        $jalur = $this->jalurEnum();
        $hasil = [];

        foreach (ProgramTmi::tryFrom($jalur->value)?->tingkat() ?? range(7, 12) as $t) {
            $hasil[$t] = $jalur->labelTingkat($t);
        }

        return $hasil === [] ? [1 => 'Kelas I'] : $hasil;
    }

    /** @return list<array{mapel: Mapel, bidang: string, peta: array{silabus: Silabus|null, sumber: list<array{silabus: Silabus, semester: int|null, label: string, catatan: string|null}>, butir: Collection<int, SilabusButir>}}> */
    private function daftar(): array
    {
        $jalur = $this->jalurEnum();
        $hasil = [];
        // shortcut: 2–3 kueri per mapel (± 30 mapel); gabungkan bila satu jalur melebihi ± 100 mapel.
        $mapel = Mapel::query()->with('bidangStudi')
            ->whereIn('rumpun', array_map(fn (RumpunMapel $r): string => $r->value, array_values(array_filter(RumpunMapel::cases(), fn (RumpunMapel $r): bool => $r->tipeRombel() === $jalur->tipeRombel()))))
            ->whereIn('id', Silabus::query()->where('tahun_ajaran', (string) $this->ta)->select('mapel_id'))
            ->orderBy('urutan')->orderBy('nama')->get();

        foreach ($mapel as $m) {
            $peta = app(PetaSilabus::class)->untuk($m->id, (string) $this->ta, $jalur, $this->tingkat, Semester::from($this->semester));

            if ($peta['sumber'] !== []) {
                $hasil[] = ['mapel' => $m, 'bidang' => $m->bidangStudi->nama ?? 'Lainnya', 'peta' => $peta];
            }
        }

        return $hasil;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pemetaan')->label('Atur pemetaan')->icon(Heroicon::OutlinedArrowsRightLeft)->color('gray')
                ->visible(fn (): bool => $this->mapel !== null && $this->jalurEnum() === JalurKurikulum::Intensif && Aksi::bisa('silabus.kelola'))
                ->modalHeading(fn (): string => 'Materi '.$this->jalurEnum()->labelTingkat($this->tingkat).' semester '.Semester::from($this->semester)->getLabel())
                ->modalDescription('Tentukan kelas asal materi. Kosongkan semester asal untuk memakai seluruh materi kelas itu.')
                ->fillForm(fn (): array => ['sumber' => SilabusPemetaan::query()->where('mapel_id', $this->mapel)->where('tahun_ajaran', (string) $this->ta)
                    ->where('tingkat', $this->tingkat)->where('semester', $this->semester)->orderBy('urutan')->get(['silabus_id', 'semester_sumber', 'catatan'])->toArray()])
                ->schema([
                    Repeater::make('sumber')->label('Sumber materi')->addActionLabel('Tambah sumber')->defaultItems(0)->reorderable()->columns(2)->schema([
                        Select::make('silabus_id')->label('Kelas asal')->required()->options(fn (): array => Silabus::query()->where('mapel_id', $this->mapel)
                            ->where('tahun_ajaran', (string) $this->ta)->orderBy('jalur')->orderBy('tingkat')->get()->mapWithKeys(fn (Silabus $s): array => [$s->id => $s->labelTingkat()])->all()),
                        Select::make('semester_sumber')->label('Semester asal')->options(Semester::class)->placeholder('Seluruh materi'),
                        TextInput::make('catatan')->label('Catatan')->maxLength(200)->columnSpanFull(),
                    ]),
                ])
                ->action(fn (array $data) => Aksi::modal(app(AturPemetaanSilabus::class), [
                    'mapel_id' => $this->mapel, 'tahun_ajaran' => (string) $this->ta, 'tingkat' => $this->tingkat, 'semester' => $this->semester,
                    'sumber' => array_map(fn (array $s): array => Aksi::polos($s), array_values($data['sumber'] ?? [])),
                ])),
            Action::make('kelola')->label('Kelola silabus')->icon(Heroicon::OutlinedPencilSquare)
                ->visible(fn (): bool => Aksi::bisa('silabus.kelola'))
                ->url(fn (): string => SilabusResource::getUrl('index')),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $daftar = $this->daftar();
        $terpilih = collect($daftar)->first(fn (array $d): bool => $d['mapel']->id === $this->mapel);

        return [
            'pilihanJalur' => JalurKurikulum::cases(),
            'pilihanTingkat' => $this->pilihanTingkat(),
            'pilihanTahun' => self::pilihanTahun(),
            'labelTingkat' => $this->jalurEnum()->labelTingkat($this->tingkat),
            'tipe' => $this->jalurEnum()->tipeRombel(),
            'daftar' => $daftar,
            'terpilih' => $terpilih,
        ];
    }
}
