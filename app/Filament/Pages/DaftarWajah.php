<?php

namespace App\Filament\Pages;

use App\Actions\Absensi\DaftarkanWajah;
use App\Agent\ActionRunner;
use App\Enums\JenisOrang;
use App\Enums\JenisPersetujuanData;
use App\Filament\Support\Aksi;
use App\Models\FaceEmbedding;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Queries\PersetujuanBerlaku;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Pendaftaran wajah santri/pegawai: 3 sampel kamera → hanya embedding yang dikirim & disimpan terenkripsi (D-040).
 * Dibuka dari Persetujuan Data Wali (santri) atau Data Ustadz/Tendik (pegawai). Tidak tampil di navigasi.
 */
class DaftarWajah extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'daftar-wajah';

    protected static ?string $title = 'Daftarkan Wajah';

    protected string $view = 'filament.pages.kehadiran.daftar-wajah';

    protected Width|string|null $maxContentWidth = Width::ThreeExtraLarge;

    #[Url]
    public string $jenis = 'santri';

    #[Url]
    public int $id = 0;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('absensi_wajah.daftar') ?? false;
    }

    public function mount(): void
    {
        abort_if($this->orang() === null, 404);
    }

    private function orang(): Santri|Pegawai|null
    {
        $jenis = JenisOrang::tryFrom($this->jenis);

        // Lewat model biasa agar global scope unit membatasi ke unit pengguna.
        return match ($jenis) {
            JenisOrang::Santri => Santri::query()->find($this->id),
            JenisOrang::Pegawai => Pegawai::query()->with('user')->find($this->id),
            null => null,
        };
    }

    /**
     * @param  list<list<float>>  $sampel
     * @return array{ok: bool, pesan: string, peringatan?: list<string>}
     */
    public function simpan(array $sampel, bool $persetujuanDiri = false): array
    {
        try {
            $hasil = app(ActionRunner::class)->run(app(DaftarkanWajah::class), Aksi::actor(), [
                'person_type' => $this->jenis,
                'person_id' => $this->id,
                'sampel' => $sampel,
                'persetujuan_diri' => $persetujuanDiri,
            ]);
        } catch (ValidationException $e) {
            return ['ok' => false, 'pesan' => (string) (Arr::first(Arr::flatten($e->errors())) ?? 'Data tidak valid.')];
        } catch (AuthorizationException $e) {
            return ['ok' => false, 'pesan' => $e->getMessage()];
        }

        return ['ok' => $hasil->isOk(), 'pesan' => (string) $hasil->message, 'peringatan' => $hasil->warnings];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $orang = $this->orang();
        $santri = $orang instanceof Santri;

        return [
            'nama' => $santri ? $orang->nama : $orang?->nama(),
            'santri' => $santri,
            'bolehWajah' => ! $orang instanceof Santri || app(PersetujuanBerlaku::class)->boleh($orang->id, JenisPersetujuanData::Wajah),
            'jumlahLama' => FaceEmbedding::query()->where('person_type', $this->jenis)->where('person_id', $this->id)->count(),
            'kembali' => $santri ? PersetujuanDataWali::getUrl() : url()->previous(),
            'urlFaceApi' => asset('js/nuqth/face-api/face-api.js'),
            'urlModel' => asset('js/nuqth/face-api/model'),
            'urlWajahJs' => asset('js/nuqth/wajah.js'),
        ];
    }
}
