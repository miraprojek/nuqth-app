<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\AturUjianTulis;
use App\Actions\Ujian\HapusJadwalTulis;
use App\Actions\Ujian\SimpanJadwalTulis;
use App\Actions\Ujian\SusunJadwalOtomatis;
use App\Enums\ModaUjian;
use App\Enums\PolaKursi;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Models\Mapel;
use App\Models\UjianTulisJadwal;
use App\Queries\Ujian\RadarUjian;
use App\Support\Ujian\TataTulis;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Jadwal ujian tulis (Tahap 12C-2, D-150): kisi hari × sesi, susun otomatis dengan pratinjau, seret-lepas atau menu
 * "Pindahkan", dan Conflict Radar di sisi kanan.
 */
class JadwalTulisEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.jadwal-tulis';

    protected static ?string $navigationLabel = 'Jadwal tulis';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    /** @var array{ditempatkan: int, terkunci: int, gagal: list<string>, rincian: list<array{nama: string, tingkat: int, bobot: int, tanggal: string, sesi: int}>, ulang: bool}|null */
    public ?array $pratinjau = null;

    protected static function modaHalaman(): array
    {
        return [ModaUjian::Tulis, ModaUjian::Campuran];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('susun')->label('Susun otomatis')->icon(Heroicon::OutlinedSparkles)->visible(fn (): bool => $this->bisaSusun())
                ->modalDescription('Mapel berat disebar ke hari berbeda dan diletakkan di sesi pagi. Jadwal terkunci tidak digeser. Hasilnya tampil dulu sebagai pratinjau.')
                ->schema([Toggle::make('ulang')->label('Susun ulang jadwal yang tidak terkunci')->default(true)->helperText('Mati = hanya mengisi mapel yang belum terjadwal.')])
                ->modalSubmitActionLabel('Lihat pratinjau')
                ->action(function (array $data): void {
                    $input = ['ujian_event_id' => $this->event()->id, 'ulang' => (bool) ($data['ulang'] ?? true)];

                    try {
                        $hasil = Aksi::jalankan(app(SusunJadwalOtomatis::class), $input, dryRun: true);
                    } catch (ValidationException $e) {
                        Aksi::beritahuGagal(implode(' ', array_merge(...array_values($e->errors()))));

                        return;
                    }

                    $this->pratinjau = [...$hasil->data, 'ulang' => $input['ulang']];
                }),
            Action::make('tambah')->label('Tambah jadwal')->icon(Heroicon::OutlinedPlus)->color('gray')->visible(fn (): bool => $this->bisaSusun())
                ->schema($this->isianJadwal(baru: true))
                ->action(fn (array $data) => $this->simpan($data)),
            Action::make('atur')->label('Pengaturan')->icon(Heroicon::OutlinedCog6Tooth)->color('gray')->visible(fn (): bool => $this->bisaSusun())->modalWidth('3xl')
                ->fillForm(fn (): array => TataTulis::atur($this->event()))
                ->schema([
                    Repeater::make('slot')->label('Sesi per hari')->addActionLabel('Tambah sesi')->minItems(1)->maxItems(6)->columns(2)->reorderable(false)->schema([
                        TimePicker::make('mulai')->label('Mulai')->seconds(false)->required(),
                        TimePicker::make('selesai')->label('Selesai')->seconds(false)->required()->after('mulai'),
                    ]),
                    TextInput::make('maks_sesi_hari')->label('Batas ujian per hari bagi satu peserta')->numeric()->minValue(1)->maxValue(6)->required(),
                    TextInput::make('pengawas_per_ruang')->label('Pengawas per ruang')->numeric()->minValue(1)->maxValue(4)->required(),
                    TextInput::make('cadangan_per_sesi')->label('Pengawas cadangan per sesi')->numeric()->minValue(0)->maxValue(10)->required(),
                    Select::make('pola_kursi')->label('Pola kursi')->options(PolaKursi::class)->required(),
                    Select::make('mapel_nonaktif')->label('Mapel yang tidak diujikan tulis di event ini')->multiple()->searchable()
                        ->options(fn (): array => Mapel::query()->whereIn('id', $this->semuaMapel())->orderBy('nama')->pluck('nama', 'id')->all()),
                ])
                ->action(fn (array $data) => $this->kerjakan(app(AturUjianTulis::class), [
                    ...Aksi::polos($data),
                    'slot' => array_values(array_map(fn (array $s): array => ['mulai' => substr((string) $s['mulai'], 0, 5), 'selesai' => substr((string) $s['selesai'], 0, 5)], $data['slot'] ?? [])),
                    'mapel_nonaktif' => array_values($data['mapel_nonaktif'] ?? []),
                ])),
        ];
    }

    /** Dibuka dari kartu jadwal & radar (mountAction), tidak tampil di kepala halaman. */
    public function ubahJadwalAction(): Action
    {
        return Action::make('ubahJadwal')->visible(fn (): bool => $this->bisaSusun())->modalHeading('Pindahkan jadwal')->schema($this->isianJadwal(baru: false))
            ->fillForm(fn (array $arguments): array => ($j = UjianTulisJadwal::query()->find($arguments['id'] ?? 0)) === null ? [] : [
                'tanggal' => $j->tanggal->toDateString(), 'sesi_ke' => $j->sesi_ke, 'dikunci' => $j->dikunci,
            ])
            ->action(fn (array $data, array $arguments) => $this->simpan([...$data, 'ujian_tulis_jadwal_id' => (int) $arguments['id']]))
            ->extraModalFooterActions(fn (Action $action): array => [
                Action::make('hapusJadwal')->label('Hapus jadwal')->color('danger')->requiresConfirmation()
                    ->action(function () use ($action): void {
                        Aksi::modal(app(HapusJadwalTulis::class), ['ujian_tulis_jadwal_id' => (int) ($action->getArguments()['id'] ?? 0)]);
                        $this->pratinjau = null;
                    })->cancelParentActions(),
            ]);
    }

    /** @return list<Component> */
    private function isianJadwal(bool $baru): array
    {
        $hari = fn (): array => collect(TataTulis::hari($this->event()))->mapWithKeys(fn (string $t): array => [$t => Carbon::parse($t)->translatedFormat('l, d M Y')])->all();
        $sesi = fn (): array => collect(TataTulis::atur($this->event())['slot'])->mapWithKeys(fn (array $s, int $i): array => [$i + 1 => 'Sesi '.($i + 1)." ({$s['mulai']}–{$s['selesai']})"])->all();

        return array_values(array_filter([
            $baru ? Select::make('butir')->label('Mapel & tingkat')->required()->searchable()
                ->options(fn (): array => collect(TataTulis::butir($this->event()))->mapWithKeys(fn (array $b): array => [$b['kunci'] => "{$b['nama']} · tingkat {$b['tingkat']}"])->all()) : null,
            Select::make('tanggal')->label('Hari')->options($hari)->required(),
            Select::make('sesi_ke')->label('Sesi')->options($sesi)->required(),
            Toggle::make('dikunci')->label('Kunci posisi')->helperText('Jadwal terkunci tidak digeser oleh Susun otomatis.'),
        ]));
    }

    /** @param  array<string, mixed>  $data */
    private function simpan(array $data): void
    {
        $input = Aksi::polos($data);

        if (isset($input['butir'])) {
            [$input['mapel_id'], $input['tingkat']] = array_map(intval(...), explode('-', (string) $input['butir']));
            unset($input['butir']);
        }

        Aksi::modal(app(SimpanJadwalTulis::class), ['ujian_event_id' => $this->event()->id, ...$input]);
        $this->pratinjau = null;
    }

    /** Dipanggil seret-lepas kartu jadwal ke sel lain. */
    public function pindahkan(int $id, string $tanggal, int $sesi): void
    {
        if ($this->bisaSusun()) {
            Aksi::jalankanAtauBeritahu(app(SimpanJadwalTulis::class), ['ujian_tulis_jadwal_id' => $id, 'tanggal' => $tanggal, 'sesi_ke' => $sesi]);
            $this->pratinjau = null;
        }
    }

    public function kunci(int $id): void
    {
        $jadwal = UjianTulisJadwal::query()->where('ujian_event_id', $this->event()->id)->find($id);

        if ($jadwal !== null && $this->bisaSusun()) {
            Aksi::jalankanAtauBeritahu(app(SimpanJadwalTulis::class), ['ujian_tulis_jadwal_id' => $id, 'tanggal' => $jadwal->tanggal->toDateString(),
                'sesi_ke' => $jadwal->sesi_ke, 'dikunci' => ! $jadwal->dikunci], $jadwal->dikunci ? 'Kunci dilepas.' : 'Jadwal dikunci.');
        }
    }

    public function terapkan(): void
    {
        if ($this->pratinjau !== null && $this->bisaSusun()) {
            Aksi::jalankanAtauBeritahu(app(SusunJadwalOtomatis::class), ['ujian_event_id' => $this->event()->id, 'ulang' => $this->pratinjau['ulang']]);
        }

        $this->pratinjau = null;
    }

    public function batalPratinjau(): void
    {
        $this->pratinjau = null;
    }

    /** @return list<int> */
    private function semuaMapel(): array
    {
        return DB::table('mapel_kelas')->join('ujian_event_kelas as ek', 'ek.kelas_id', '=', 'mapel_kelas.kelas_id')
            ->where('ek.ujian_event_id', $this->event()->id)->distinct()->pluck('mapel_kelas.mapel_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $event = $this->event();
        $jadwal = $event->jadwalTulis()->with(['mapel', 'kelas.kelasModel', 'naskah'])->get();
        $butir = TataTulis::butir($event);
        $terjadwal = $jadwal->map(fn (UjianTulisJadwal $j): string => "{$j->mapel_id}-{$j->tingkat}")->all();
        $radar = RadarUjian::untuk($event);
        $perJadwal = [];

        foreach ($radar as $t) {
            if ($t['jadwal_id'] !== null) {
                $perJadwal[$t['jadwal_id']][] = $t;
            }
        }

        return [
            'event' => $event,
            'hari' => TataTulis::hari($event),
            'slot' => TataTulis::atur($event)['slot'],
            'sel' => $jadwal->groupBy(fn (UjianTulisJadwal $j): string => $j->tanggal->toDateString().'|'.$j->sesi_ke),
            'belum' => array_values(array_diff_key($butir, array_flip($terjadwal))),
            'jumlahButir' => count($butir),
            'radar' => $radar,
            'radarJadwal' => $perJadwal,
            'bisaSusun' => $this->bisaSusun(),
        ];
    }
}
