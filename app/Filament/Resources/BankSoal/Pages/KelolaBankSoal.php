<?php

namespace App\Filament\Resources\BankSoal\Pages;

use App\Actions\Cbt\DuplikatBank;
use App\Actions\Cbt\DuplikatSoal;
use App\Actions\Cbt\HapusSoalBank;
use App\Actions\Cbt\ImporSoal;
use App\Actions\Cbt\SimpanSoalBank;
use App\Actions\Cbt\UrutkanSoal;
use App\Filament\Resources\BankSoal\BankSoalResource;
use App\Filament\Resources\BankSoal\IsianSoal;
use App\Filament\Support\Aksi;
use App\Models\BankSoal;
use App\Models\Soal;
use App\Support\Cbt\BerkasSoal;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Isi satu bank soal CBT: tulis, urutkan, duplikat, impor Excel, dan pratinjau seperti yang dilihat peserta. */
class KelolaBankSoal extends Page
{
    use InteractsWithRecord;

    protected static string $resource = BankSoalResource::class;

    protected string $view = 'filament.pages.ujian.kelola-bank';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(Aksi::bisa('bank_soal.view'), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->bank()->nama;
    }

    public function getSubheading(): string
    {
        $bank = $this->bank();

        return $bank->mapel->nama.($bank->tingkat === null ? '' : " · Tingkat {$bank->tingkat}").' · '.$bank->unit->nama;
    }

    private function bank(): BankSoal
    {
        /** @var BankSoal $b */
        $b = $this->getRecord();

        return $b;
    }

    private function bisaUbah(): bool
    {
        return Aksi::bisa('bank_soal.kelola') && ! $this->bank()->terkunci();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tambah')->label('Tulis soal')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => $this->bisaUbah())
                ->slideOver()->modalWidth('4xl')->modalHeading('Soal baru')->modalSubmitActionLabel('Simpan')
                ->schema(fn (): array => IsianSoal::skema($this->bank()))
                ->action(fn (array $data) => $this->simpan($data)),
            Action::make('impor')->label('Impor Excel')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')->visible(fn (): bool => $this->bisaUbah())
                ->modalDescription('Semua baris diperiksa dulu. Satu baris salah berarti tidak ada soal yang disimpan.')
                ->schema([
                    FileUpload::make('berkas')->label('Berkas .xlsx')->required()->storeFiles(false)->disk('local')->maxSize(5120)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
                    Radio::make('mode')->label('Cara impor')->required()->default('tambah')
                        ->options(['tambah' => 'Tambahkan setelah soal yang ada', 'ganti' => 'Ganti semua soal'])->descriptions(['ganti' => 'Soal lama diarsipkan.']),
                ])
                ->modalSubmitActionLabel('Periksa & impor')
                ->action(fn (array $data) => $this->impor($data)),
            ActionGroup::make([
                Action::make('template')->label('Unduh template Excel')->icon(Heroicon::OutlinedArrowDownTray)->action(fn (): BinaryFileResponse => $this->template()),
                Action::make('duplikat')->label('Duplikat bank')->icon(Heroicon::OutlinedDocumentDuplicate)->visible(fn (): bool => Aksi::bisa('bank_soal.kelola'))
                    ->schema([TextInput::make('nama')->label('Nama bank baru')->required()->maxLength(150)->default(fn (): string => mb_substr($this->bank()->nama, 0, 140).' (salinan)')])
                    ->action(function (array $data): void {
                        $hasil = Aksi::modal(app(DuplikatBank::class), ['bank_soal_id' => $this->bank()->id, 'nama' => $data['nama']]);
                        $this->redirect(BankSoalResource::getUrl('kelola', ['record' => $hasil->data['id']]));
                    }),
            ])->label('Lainnya')->icon(Heroicon::OutlinedEllipsisHorizontal)->button()->color('gray'),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function simpan(array $data, ?int $soalId = null): void
    {
        Aksi::modal(app(SimpanSoalBank::class), [...IsianSoal::keButir($data), 'bank_soal_id' => $this->bank()->id, 'soal_id' => $soalId]);
        $this->bank()->refresh();
    }

    /** @param  array<string, mixed>  $data */
    private function impor(array $data): void
    {
        /** @var TemporaryUploadedFile $berkas */
        $berkas = $data['berkas'];

        try {
            $baris = BerkasSoal::baca($berkas->getRealPath(), $berkas->getClientOriginalName());
        } catch (ValidationException $e) {
            Aksi::beritahuGagal(implode(' ', Arr::flatten($e->errors())));

            throw new Halt;
        }

        Aksi::modal(app(ImporSoal::class), ['bank_soal_id' => $this->bank()->id, 'mode' => $data['mode'], 'baris_soal' => $baris]);
        $this->bank()->refresh();
    }

    private function template(): BinaryFileResponse
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'soal');
        BerkasSoal::tulisTemplate($path);

        return response()->download($path, 'template-soal-cbt.xlsx')->deleteFileAfterSend();
    }

    private function soal(mixed $id): Soal
    {
        return Soal::query()->where('bank_soal_id', $this->bank()->id)->findOrFail($id);
    }

    public function ubahAction(): Action
    {
        return Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->size('sm')->visible(fn (): bool => $this->bisaUbah())
            ->slideOver()->modalWidth('4xl')->modalHeading(fn (array $arguments): string => 'Ubah soal nomor '.$this->soal($arguments['soal'])->nomor)->modalSubmitActionLabel('Simpan')
            ->fillForm(fn (array $arguments): array => IsianSoal::dariSoal($this->soal($arguments['soal'])))
            ->schema(fn (): array => IsianSoal::skema($this->bank()))
            ->action(fn (array $data, array $arguments) => $this->simpan($data, (int) $arguments['soal']));
    }

    public function duplikatSoalAction(): Action
    {
        return Action::make('duplikatSoal')->label('Duplikat')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')->size('sm')->visible(fn (): bool => $this->bisaUbah())
            ->action(fn (array $arguments) => Aksi::jalankanAtauBeritahu(app(DuplikatSoal::class), ['bank_soal_id' => $this->bank()->id, 'soal_id' => $arguments['soal']]));
    }

    public function hapusSoalAction(): Action
    {
        return Action::make('hapusSoal')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')->size('sm')->visible(fn (): bool => $this->bisaUbah())
            ->requiresConfirmation()->action(fn (array $arguments) => Aksi::jalankanAtauBeritahu(app(HapusSoalBank::class), ['bank_soal_id' => $this->bank()->id, 'soal_id' => $arguments['soal']]));
    }

    /** Geser satu soal naik (-1) atau turun (+1). */
    public function geser(int $soalId, int $arah): void
    {
        $ids = array_map(intval(...), $this->bank()->soal()->pluck('id')->all());
        $i = array_search($soalId, $ids, true);
        $j = $i === false ? -1 : $i + ($arah < 0 ? -1 : 1);

        if ($i === false || ! isset($ids[$j])) {
            return;
        }

        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        Aksi::jalankanAtauBeritahu(app(UrutkanSoal::class), ['bank_soal_id' => $this->bank()->id, 'soal_ids' => $ids]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $soal = $this->bank()->soal()->get();

        return [
            'bank' => $this->bank(),
            'soal' => $soal,
            'bisaUbah' => $this->bisaUbah(),
            'totalBobot' => $soal->sum(fn (Soal $s): float => (float) $s->bobot),
            'perJenis' => $soal->countBy(fn (Soal $s): string => $s->jenis->singkatan()),
        ];
    }
}
