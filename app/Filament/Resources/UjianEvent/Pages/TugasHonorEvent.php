<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\AturHonor;
use App\Actions\Ujian\IsiTugasOtomatis;
use App\Actions\Ujian\KirimPenugasanUjian;
use App\Actions\Ujian\SimpanPetugas;
use App\Actions\Ujian\SimpanTugas;
use App\Enums\ModaUjian;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use App\Models\UjianTugas;
use App\Queries\Ujian\EstimasiHonor;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/**
 * Tugas ujian (pembagian petugas merata) dan estimasi honor bruto + draf RAB (Tahap 12C-2, D-159/D-160).
 * Estimasi bukan dokumen pembayaran: tanpa jurnal, kuitansi, atau pajak.
 */
class TugasHonorEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.tugas-honor';

    protected static ?string $navigationLabel = 'Tugas & honor';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    #[Url]
    public string $tab = 'tugas';

    protected static function modaHalaman(): array
    {
        return ModaUjian::cases();
    }

    /** @return array<string, string> */
    private function hari(): array
    {
        $e = $this->event();
        $hari = [];

        for ($d = $e->tanggal_mulai->copy(); $d->lte($e->tanggal_selesai); $d->addDay()) {
            $hari[$d->toDateString()] = $d->translatedFormat('D d M');
        }

        return $hari;
    }

    protected function getHeaderActions(): array
    {
        $kelola = fn (): bool => $this->terbuka();

        return [
            Action::make('isiOtomatis')->label('Isi petugas otomatis')->icon(Heroicon::OutlinedSparkles)->color('gray')
                ->visible(fn (): bool => $kelola() && $this->tab === 'tugas')->requiresConfirmation()
                ->modalDescription('Isian otomatis lama diganti; isian manual tetap.')
                ->action(fn () => $this->kerjakan(app(IsiTugasOtomatis::class))),
            Action::make('kabari')->label('Kirim pemberitahuan tugas')->icon(Heroicon::OutlinedBellAlert)->color('gray')
                ->visible(fn (): bool => $kelola() && $this->tab === 'tugas')->requiresConfirmation()
                ->modalDescription('Setiap panitia, pengawas, penguji, petugas, dan penyusun naskah menerima satu pesan berisi seluruh tugasnya. Orang yang tugasnya tidak berubah tidak dikirimi ulang.')
                ->action(fn () => $this->kerjakan(app(KirimPenugasanUjian::class))),
            Action::make('tarif')->label('Tarif & RAB')->icon(Heroicon::OutlinedBanknotes)->color('gray')
                ->visible(fn (): bool => $this->tab === 'honor' && $this->terbuka('ujian_event.honor'))
                ->fillForm(fn (): array => ['tarif' => $this->event()->atur('honor')['tarif'] ?? [], 'rab_lain' => $this->event()->atur('honor')['rab_lain'] ?? []])
                ->schema([
                    ...array_map(fn (string $k, array $t) => TextInput::make("tarif.{$k}")->label("{$t[0]} (Rp/{$t[1]})")->integer()->minValue(0)->prefix('Rp'), array_keys(EstimasiHonor::TARIF), EstimasiHonor::TARIF),
                    Repeater::make('rab_lain')->label('Pos RAB lain (konsumsi, ATK, cetak, …)')->defaultItems(0)->columns(4)->schema([
                        TextInput::make('uraian')->required()->maxLength(120)->columnSpan(2),
                        TextInput::make('volume')->integer()->minValue(1)->required(),
                        TextInput::make('satuan')->required()->maxLength(30),
                        TextInput::make('harga')->label('Harga satuan')->integer()->minValue(0)->required()->prefix('Rp')->columnSpan(2),
                    ]),
                ])
                ->action(fn (array $data) => $this->kerjakan(app(AturHonor::class), ['tarif' => $data['tarif'] ?? [], 'rab_lain' => $data['rab_lain'] ?? []])),
        ];
    }

    public function tugasAction(): Action
    {
        return Action::make('tugas')->label(fn (array $arguments): string => isset($arguments['id']) ? 'Ubah tugas' : 'Tugas baru')
            ->fillForm(function (array $arguments): array {
                $t = isset($arguments['id']) ? UjianTugas::query()->find($arguments['id']) : null;

                return $t === null ? ['kebutuhan' => array_fill_keys(array_keys($this->hari()), 0)]
                    : ['nama' => $t->nama, 'keterangan' => $t->keterangan, 'jk' => $t->jk?->value, 'boleh_rangkap' => $t->boleh_rangkap,
                        'kebutuhan' => array_replace(array_fill_keys(array_keys($this->hari()), 0), $t->kebutuhan)];
            })
            ->schema(fn (): array => [
                TextInput::make('nama')->required()->maxLength(80)->placeholder('mis. Piket konsumsi'),
                TextInput::make('keterangan')->maxLength(300),
                Radio::make('jk')->label('Khusus')->options(['' => 'Semua', 'L' => 'Putra', 'P' => 'Putri'])->inline(),
                Toggle::make('boleh_rangkap')->label('Boleh dirangkap dengan mengawas/menguji'),
                ...array_map(fn (string $d, string $label) => TextInput::make("kebutuhan.{$d}")->label("Orang · {$label}")->integer()->minValue(0)->maxValue(50),
                    array_keys($this->hari()), $this->hari()),
            ])
            ->action(fn (array $data, array $arguments) => $this->kerjakan(app(SimpanTugas::class), [
                'id' => $arguments['id'] ?? null, 'nama' => $data['nama'], 'keterangan' => $data['keterangan'] ?? null, 'jk' => ($data['jk'] ?? '') ?: null,
                'boleh_rangkap' => (bool) ($data['boleh_rangkap'] ?? false), 'kebutuhan' => array_map('intval', $data['kebutuhan'] ?? []),
            ]));
    }

    public function hapusTugasAction(): Action
    {
        return Action::make('hapusTugas')->label('Hapus tugas')->color('danger')->requiresConfirmation()
            ->action(fn (array $arguments) => $this->kerjakan(app(SimpanTugas::class), ['id' => (int) $arguments['id'], 'hapus' => true]));
    }

    public function petugasAction(): Action
    {
        return Action::make('petugas')->label('Tambah petugas')
            ->schema([
                Select::make('pegawai_id')->label('Pegawai')->options(fn () => Pilihan::pegawai(false))->searchable(),
                Pilihan::santri('santri_id', label: 'atau santri senior'),
                TextInput::make('nama_lain')->label('atau nama orang luar')->maxLength(80),
            ])
            ->action(fn (array $data, array $arguments) => $this->kerjakan(app(SimpanPetugas::class), array_filter([
                'ujian_tugas_id' => (int) $arguments['tugas'], 'tanggal' => (string) $arguments['tanggal'],
                'pegawai_id' => $data['pegawai_id'] ?? null, 'santri_id' => $data['santri_id'] ?? null, 'nama_lain' => ($data['nama_lain'] ?? '') ?: null,
            ], fn (mixed $v): bool => $v !== null)));
    }

    public function hapusPetugasAction(): Action
    {
        return Action::make('hapusPetugas')->label('Hapus petugas')->color('danger')->requiresConfirmation()
            ->action(fn (array $arguments) => $this->kerjakan(app(SimpanPetugas::class), ['hapus_id' => (int) $arguments['id']]));
    }

    protected function getViewData(): array
    {
        $event = $this->event();
        $honor = Aksi::bisa('ujian_event.honor');

        return [
            'tab' => $honor ? $this->tab : 'tugas', 'bolehHonor' => $honor, 'kelola' => $this->terbuka(), 'hari' => $this->hari(),
            'tugas' => UjianTugas::query()->where('ujian_event_id', $event->id)->orderBy('urutan')
                ->with(['petugas' => fn ($q) => $q->orderBy('tanggal'), 'petugas.pegawai.user:id,name', 'petugas.santri:id,nama'])->get(),
            'honor' => $honor && $this->tab === 'honor' ? EstimasiHonor::untuk($event) : null,
            'tanggalFmt' => fn (Carbon $c): string => $c->translatedFormat('D d M'),
        ];
    }
}
