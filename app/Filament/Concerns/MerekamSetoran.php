<?php

namespace App\Filament\Concerns;

use App\Actions\Tahfidz\HapusAudioSetoran;
use App\Actions\Tahfidz\SimpanAudioSetoran;
use App\Filament\Support\Aksi;
use App\Support\Tahfidz\BerkasAudio;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Perekam pada setoran yang sudah tercatat: halaman Setoran Hafalan dan Progres Tahfidz. */
trait MerekamSetoran
{
    use WithFileUploads;

    #[Locked]
    public ?int $rekamId = null;

    /** @var TemporaryUploadedFile|null */
    public $audioBaru = null;

    public ?int $durasiBaru = null;

    public function bukaPerekam(?int $setoranId): void
    {
        $this->rekamId = $setoranId;
        $this->audioBaru = $this->durasiBaru = null;
    }

    public function simpanRekaman(): void
    {
        if ($this->rekamId === null || ! $this->audioBaru instanceof TemporaryUploadedFile) {
            Aksi::beritahuGagal('Rekam atau pilih berkas suara dulu.');

            return;
        }

        $galat = $this->kirimAudio($this->rekamId, $this->audioBaru, $this->durasiBaru);

        if ($galat !== null) {
            Aksi::beritahuGagal($galat);

            return;
        }

        Notification::make()->title('Rekaman setoran tersimpan')->success()->send();
        $this->bukaPerekam(null);
    }

    public function hapusAudioAction(): Action
    {
        return Action::make('hapusAudio')->label('Hapus rekaman')->icon(Heroicon::OutlinedTrash)->color('danger')->size('sm')->link()
            ->modalHeading('Hapus rekaman setoran')->modalDescription('Rekaman tidak lagi bisa diputar siapa pun. Catatan setorannya tetap ada.')
            ->schema([TextInput::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(200)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(HapusAudioSetoran::class), ['audio_id' => (int) $arguments['id'], 'alasan' => $data['alasan']]));
    }

    /** Pesan galat, atau null bila tersimpan. */
    protected function kirimAudio(int $setoranId, TemporaryUploadedFile $berkas, ?int $durasi): ?string
    {
        $path = null;

        try {
            $path = BerkasAudio::simpanUnggahan($berkas);
            $hasil = Aksi::jalankan(app(SimpanAudioSetoran::class), ['setoran_id' => $setoranId, 'path' => $path, 'durasi_detik' => $durasi]);

            if ($hasil->isOk()) {
                return null;
            }

            $galat = (string) $hasil->message;
        } catch (ValidationException $e) {
            $galat = implode(' ', Arr::flatten($e->errors()));
        } catch (AuthorizationException $e) {
            $galat = $e->getMessage();
        }

        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }

        return $galat;
    }
}
