<?php

namespace App\Filament\Pages;

use App\Actions\Absensi\AbsenWajahMandiri;
use App\Agent\ActionRunner;
use App\Enums\JenisOrang;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\AbsensiPegawai;
use App\Models\AbsensiWajah;
use App\Models\FaceEmbedding;
use App\Support\AksesKelas;
use App\Support\Geo;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Absen masuk/pulang pegawai dari HP dengan wajah + lokasi (SPEC §6.4). Mobile-first.
 * Kamera & face-api berjalan di browser; server menerima embedding + koordinat (+ foto bukti bila di luar geofence).
 */
class AbsenWajahSaya extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFaceSmile;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Absen Masuk/Pulang';

    protected static ?string $title = 'Absen Masuk/Pulang';

    protected static ?string $slug = 'absen/wajah';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.kehadiran.absen-wajah-saya';

    protected Width|string|null $maxContentWidth = Width::ThreeExtraLarge;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('absensi_wajah.mandiri') && AksesKelas::pegawaiId($user->id) !== null;
    }

    public function getSubheading(): string
    {
        return now()->translatedFormat('l, j F Y');
    }

    /**
     * Dipanggil dari Alpine setelah wajah & lokasi terbaca.
     *
     * @param  list<float>  $embedding
     * @return array{ok: bool, pesan: string, perluBukti: bool, menunggu?: bool}
     */
    public function kirim(array $embedding, float $lat, float $lng, ?float $akurasi = null, bool $mocked = false, ?string $foto = null, ?string $keterangan = null): array
    {
        try {
            $hasil = app(ActionRunner::class)->run(app(AbsenWajahMandiri::class), Aksi::actor(), array_filter([
                'embedding' => $embedding,
                'lat' => $lat,
                'lng' => $lng,
                'akurasi' => $akurasi,
                'mocked' => $mocked,
                'foto' => $foto,
                'keterangan' => $keterangan,
            ], fn (mixed $v): bool => $v !== null && $v !== ''));
        } catch (ValidationException $e) {
            $galat = $e->errors();
            $perluBukti = isset($galat['foto']) || isset($galat['keterangan']);

            return ['ok' => false, 'pesan' => (string) (Arr::first(Arr::flatten($galat)) ?? 'Data tidak valid.'), 'perluBukti' => $perluBukti];
        } catch (AuthorizationException $e) {
            return ['ok' => false, 'pesan' => $e->getMessage(), 'perluBukti' => false];
        }

        return [
            'ok' => $hasil->isOk(),
            'pesan' => (string) $hasil->message,
            'perluBukti' => false,
            'menunggu' => is_array($hasil->data) && ($hasil->data['status'] ?? null) === 'menunggu',
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $pegawaiId = (int) AksesKelas::pegawaiId((int) auth()->id());

        return [
            'hariIni' => AbsensiPegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('pegawai_id', $pegawaiId)->whereDate('tanggal', today())->first(),
            'terdaftar' => FaceEmbedding::query()->where('person_type', JenisOrang::Pegawai->value)->where('person_id', $pegawaiId)->exists(),
            'adaGeofence' => Geo::titik() !== [],
            'riwayat' => AbsensiWajah::query()->withoutGlobalScopes()->whereNull('deleted_at')
                ->where('person_type', JenisOrang::Pegawai->value)->where('person_id', $pegawaiId)
                ->latest('waktu')->limit(10)->get(),
            'urlFaceApi' => asset('js/nuqth/face-api/face-api.js'),
            'urlModel' => asset('js/nuqth/face-api/model'),
            'urlWajahJs' => asset('js/nuqth/wajah.js'),
        ];
    }
}
