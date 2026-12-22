<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Lisan\AturUjianLisan;
use App\Actions\Lisan\PindahKelompok;
use App\Actions\Lisan\SimpanPenguji;
use App\Actions\Lisan\SimpanPosLisan;
use App\Actions\Lisan\SimpanTemplateLisan;
use App\Actions\Lisan\SusunKelompok;
use App\Actions\Lisan\SusunPengujiOtomatis;
use App\Actions\Lisan\SusunRotasi;
use App\Enums\ModaUjian;
use App\Enums\PeranPenguji;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanKelompok;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPenguji;
use App\Models\UjianLisanPos;
use App\Models\UjianLisanTemplate;
use App\Support\Lisan\TataLisan;
use App\Support\Ujian\TataTulis;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Persiapan ujian lisan (Tahap 12C-2, D-157) dalam enam langkah: pengaturan, template, pos, kelompok, rotasi Latin
 * square, dan penguji. Semua penulisan lewat Action Lisan.
 */
class PersiapanLisanEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.persiapan-lisan';

    protected static ?string $navigationLabel = 'Persiapan lisan';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMicrophone;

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
        return Aksi::bisa('ujian_lisan.kelola') && $this->event()->status->bisaDisusun();
    }

    /** @param  array<string, mixed>  $input */
    private function lisan(string $action, array $input = []): void
    {
        $this->kerjakan(app($action), $input);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('atur')->label('Pengaturan')->icon(Heroicon::OutlinedCog6Tooth)->color('gray')->visible(fn (): bool => $this->kelola())
                ->fillForm(function (): array {
                    $a = TataLisan::atur($this->event());

                    return ['hari' => $a['hari'], 'slot' => $a['slot'], 'jeda_menit' => $a['jeda_menit'], 'sebutan_l' => $a['sebutan']['L'], 'sebutan_p' => $a['sebutan']['P']];
                })
                ->schema([
                    CheckboxList::make('hari')->label('Hari ujian lisan')->required()->columns(3)
                        ->options(fn (): array => collect(TataTulis::hari($this->event()))->mapWithKeys(fn (string $h): array => [$h => Carbon::parse($h)->translatedFormat('D, d M')])->all()),
                    Repeater::make('slot')->label('Sesi per hari')->addActionLabel('Tambah sesi')->minItems(1)->maxItems(3)->columns(2)->reorderable(false)->schema([
                        TimePicker::make('mulai')->label('Mulai')->seconds(false)->required(),
                        TimePicker::make('selesai')->label('Selesai')->seconds(false)->required()->after('mulai'),
                    ]),
                    TextInput::make('jeda_menit')->label('Jeda antargiliran (menit)')->numeric()->minValue(0)->maxValue(30)->required(),
                    TextInput::make('sebutan_l')->label('Sebutan kelompok putra')->maxLength(20),
                    TextInput::make('sebutan_p')->label('Sebutan kelompok putri')->maxLength(20),
                ])
                ->action(fn (array $data) => $this->lisan(AturUjianLisan::class, [...Aksi::polos($data), 'hari' => array_values($data['hari']), 'slot' => array_values($data['slot'])])),
            Action::make('template')->label('Template baru')->icon(Heroicon::OutlinedDocumentPlus)->color('gray')->visible(fn (): bool => Aksi::bisa('ujian_lisan.kelola'))
                ->schema($this->formTemplate())
                ->action(fn (array $data) => Aksi::modal(app(SimpanTemplateLisan::class), $this->dataTemplate($data))),
        ];
    }

    /** @return array<int, mixed> */
    private function formTemplate(): array
    {
        return [
            TextInput::make('nama')->label('Nama template')->required()->maxLength(120),
            Radio::make('bahasa')->label('Bahasa blangko')->options(['id' => 'Indonesia', 'ar' => 'Arab', 'en' => 'Inggris'])->default('id')->inline()->required(),
            TextInput::make('skala_min')->label('Skala terendah')->numeric()->default(3)->minValue(0)->maxValue(9)->required(),
            TextInput::make('skala_maks')->label('Skala tertinggi')->numeric()->default(8)->minValue(1)->maxValue(10)->required(),
            Repeater::make('aspek')->label('Aspek penilaian')->minItems(1)->maxItems(10)->columns(3)->addActionLabel('Tambah aspek')->schema([
                TextInput::make('kode')->label('Kode')->required()->maxLength(20)->alphaDash(),
                TextInput::make('nama')->label('Nama')->required()->maxLength(80),
                TextInput::make('nama_arab')->label('Nama Arab')->maxLength(80)->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar']),
            ]),
            Repeater::make('predikat')->label('Predikat (batas bawah skala 0–10)')->maxItems(8)->columns(3)->defaultItems(0)->addActionLabel('Tambah predikat')->schema([
                TextInput::make('min')->label('Mulai')->numeric()->minValue(0)->maxValue(10)->required(),
                TextInput::make('nama')->label('Predikat')->required()->maxLength(40),
                TextInput::make('nama_arab')->label('Arab')->maxLength(40)->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar']),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function dataTemplate(array $data): array
    {
        return [...Aksi::polos($data), 'unit_id' => $this->event()->unit_id,
            'aspek' => array_values(array_map(Aksi::polos(...), $data['aspek'] ?? [])), 'predikat' => array_values(array_map(Aksi::polos(...), $data['predikat'] ?? []))];
    }

    public function posAction(): Action
    {
        return Action::make('pos')->modalHeading(fn (array $arguments): string => isset($arguments['id']) ? 'Ubah pos' : 'Tambah pos')
            ->fillForm(fn (array $arguments): array => ($p = UjianLisanPos::query()->find($arguments['id'] ?? 0)) === null
                ? ['maks_penguji' => 2, 'menit' => 10, 'per_giliran' => 1]
                : [...$p->only(['mapel_id', 'kode', 'ruang_id', 'maks_penguji', 'menit', 'per_giliran', 'ujian_lisan_template_id']), 'jk' => $p->jk->value])
            ->schema([
                Select::make('mapel_id')->label('Mata uji')->required()->searchable()->options(fn (): array => Mapel::query()->withoutGlobalScopes()
                    ->whereIn('id', MapelKelas::query()->withoutGlobalScopes()->whereIn('kelas_id', $this->event()->kelas()->pluck('kelas.id'))->select('mapel_id'))
                    ->orderBy('nama')->pluck('nama', 'id')->all()),
                Radio::make('jk')->label('Kelompok')->options(['L' => 'Putra', 'P' => 'Putri'])->inline()->required(),
                TextInput::make('kode')->label('Kode pos')->placeholder('Otomatis, mis. A-01')->maxLength(12),
                Select::make('ruang_id')->label('Ruang')->options(fn (): array => Pilihan::ruang($this->event()->unit_id))->searchable(),
                Select::make('ujian_lisan_template_id')->label('Template penilaian')->required()->options(fn (): array => UjianLisanTemplate::query()->where('is_aktif', true)
                    ->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', $this->event()->unit_id))->pluck('nama', 'id')->all()),
                TextInput::make('maks_penguji')->label('Penguji (1–3)')->numeric()->minValue(1)->maxValue(3)->required(),
                TextInput::make('menit')->label('Menit per giliran')->numeric()->minValue(2)->maxValue(60)->required(),
                TextInput::make('per_giliran')->label('Peserta per giliran (1–3)')->numeric()->minValue(1)->maxValue(3)->required(),
            ])
            ->action(fn (array $data, array $arguments) => $this->lisan(SimpanPosLisan::class, [...Aksi::polos($data), 'id' => $arguments['id'] ?? null]));
    }

    public function hapusPosAction(): Action
    {
        return Action::make('hapusPos')->requiresConfirmation()->color('danger')->modalHeading('Hapus pos?')
            ->action(fn (array $arguments) => $this->lisan(SimpanPosLisan::class, ['id' => (int) $arguments['id'], 'hapus' => true]));
    }

    public function kelompokAction(): Action
    {
        return Action::make('kelompok')->modalHeading('Susun kelompok')->modalDescription('Kelompok lama dan rotasinya diganti. Peserta dibagi merata per kelas, terpisah putra/putri.')
            ->schema([TextInput::make('ukuran')->label('Peserta per kelompok (sasaran)')->numeric()->minValue(2)->maxValue(60)->default(15)->required()])
            ->action(fn (array $data) => $this->lisan(SusunKelompok::class, ['ukuran' => (int) $data['ukuran']]));
    }

    public function pindahAction(): Action
    {
        return Action::make('pindah')->modalHeading('Pindahkan peserta')
            ->schema(fn (array $arguments): array => [Select::make('ujian_lisan_kelompok_id')->label('Ke kelompok')->required()
                ->options(fn (): array => UjianLisanKelompok::query()->where('ujian_event_id', $this->event()->id)
                    ->where('jk', UjianEventPeserta::query()->with('santri:id,jk')->find((int) ($arguments['id'] ?? 0))?->santri->jk->value)
                    ->orderBy('urutan')->pluck('nama', 'id')->all())])
            ->action(fn (array $data, array $arguments) => $this->lisan(PindahKelompok::class, ['ujian_event_peserta_id' => (int) $arguments['id'], 'ujian_lisan_kelompok_id' => (int) $data['ujian_lisan_kelompok_id']]));
    }

    public function rotasiAction(): Action
    {
        return Action::make('rotasi')->requiresConfirmation()->modalHeading('Susun rotasi')
            ->modalDescription('Rotasi lama diganti. Tiap kelompok menempuh tiap pos tepat sekali.')
            ->action(fn () => $this->lisan(SusunRotasi::class));
    }

    public function pengujiOtomatisAction(): Action
    {
        return Action::make('pengujiOtomatis')->requiresConfirmation()->modalHeading('Isi penguji otomatis')
            ->modalDescription('Kursi penguji yang kosong diisi pengampu mata uji, sesama jenis kelamin, lalu beban terkecil. Penguji yang ada dipertahankan.')
            ->action(fn () => $this->lisan(SusunPengujiOtomatis::class));
    }

    public function pengujiAction(): Action
    {
        return Action::make('penguji')->modalHeading('Tambah penguji')
            ->schema([
                Radio::make('peran')->label('Peran')->options(PeranPenguji::class)->default(PeranPenguji::Anggota->value)->inline()->required(),
                Select::make('pegawai_id')->label('Pegawai')->options(fn (): array => Pilihan::pegawai(false))->searchable(),
                Pilihan::santri('santri_id', label: 'atau santri senior')->helperText('Isi salah satu. Santri peserta event ini tidak bisa menjadi penguji.'),
            ])
            ->action(fn (array $data, array $arguments) => $this->lisan(SimpanPenguji::class, [...Aksi::polos($data), 'ujian_lisan_pos_id' => (int) $arguments['pos'], 'tanggal' => (string) $arguments['tanggal']]));
    }

    public function hapusPengujiAction(): Action
    {
        return Action::make('hapusPenguji')->requiresConfirmation()->color('danger')->modalHeading('Hapus penguji?')
            ->action(fn (array $arguments) => $this->lisan(SimpanPenguji::class, ['id' => (int) $arguments['id'], 'hapus' => true]));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $event = $this->event();
        $atur = TataLisan::atur($event);
        $pos = UjianLisanPos::query()->where('ujian_event_id', $event->id)->with(['mapel:id,nama', 'ruang:id,nama'])->orderBy('urutan')->orderBy('kode')->get();
        $majelis = UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->with('kelompok:id,nama')->withCount('giliran')->orderBy('mulai')->get();

        return [
            'atur' => $atur,
            'kelola' => $this->kelola(),
            'template' => UjianLisanTemplate::query()->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', $event->unit_id))->orderBy('nama')->get(),
            'pos' => $pos,
            'kelompok' => UjianLisanKelompok::query()->where('ujian_event_id', $event->id)->orderBy('urutan')
                ->with(['peserta' => fn ($q) => $q->with(['santri:id,nama', 'kelas:id,nama'])->orderBy('lisan_urutan')])->get(),
            'tanpaKelompok' => $event->peserta()->whereNull('lisan_kelompok_id')->count(),
            'rotasi' => $majelis->groupBy(fn (UjianLisanMajelis $m): string => $m->tanggal->toDateString().'|'.$m->sesi_ke),
            'hariPos' => $majelis->unique(fn (UjianLisanMajelis $m): string => $m->ujian_lisan_pos_id.'|'.$m->tanggal->toDateString())
                ->sortBy(fn (UjianLisanMajelis $m): string => $m->tanggal->toDateString())->values(),
            'penguji' => UjianLisanPenguji::query()->whereIn('ujian_lisan_pos_id', $pos->modelKeys())->with(['pegawai.user:id,name', 'santri:id,nama'])->get()
                ->groupBy(fn (UjianLisanPenguji $u): string => $u->ujian_lisan_pos_id.'|'.$u->tanggal->toDateString()),
        ];
    }
}
