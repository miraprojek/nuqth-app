<?php

namespace App\Integrations\WhatsApp;

use App\Models\WaDevice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Memilih perangkat WhatsApp per jalur (broadcast | otp), urut utama → cadangan, dengan rate limit per menit
 * per perangkat (D-094). Tanpa perangkat terdaftar: driver log di luar production; di production gagal.
 */
class WhatsAppManager
{
    public function driver(WaDevice $device): WhatsAppDriver
    {
        return match ($device->driver) {
            'gateway' => new GatewayDriver((string) $device->url, (string) $device->api_key),
            'fonnte' => new FonnteDriver((string) $device->api_key, $device->url ?: FonnteDriver::URL),
            default => new LogDriver,
        };
    }

    /** @return Collection<int, WaDevice> */
    public function perangkat(string $jalur): Collection
    {
        return WaDevice::query()->where('peran', $jalur)->where('aktif', true)->orderBy('urutan')->orderBy('id')->get();
    }

    /**
     * Kirim lewat perangkat pertama yang belum melewati batas per menit; gagal sementara → coba cadangan berikutnya.
     *
     * @return array{hasil: HasilKirim, device: WaDevice|null, tertahan: bool}
     */
    public function kirim(string $jalur, string $tujuan, string $pesan, ?string $media = null): array
    {
        $daftar = $this->perangkat($jalur);

        if ($daftar->isEmpty()) {
            return app()->isProduction()
                ? ['hasil' => HasilKirim::gagal("Belum ada perangkat WhatsApp jalur {$jalur} yang aktif.", false), 'device' => null, 'tertahan' => false]
                : ['hasil' => (new LogDriver)->kirim($tujuan, $pesan, $media), 'device' => null, 'tertahan' => false];
        }

        $hasil = null;
        $semuaPenuh = true;

        foreach ($daftar as $device) {
            $kunci = "wa-perangkat:{$device->id}";

            if (RateLimiter::tooManyAttempts($kunci, max(1, $device->batas_per_menit))) {
                continue;
            }

            $semuaPenuh = false;
            RateLimiter::hit($kunci, 60);
            $hasil = $this->driver($device)->kirim($tujuan, $pesan, $media);

            if ($hasil->berhasil || ! $hasil->bisaUlang) {
                return ['hasil' => $hasil, 'device' => $device, 'tertahan' => false];
            }
        }

        if ($semuaPenuh) {
            return ['hasil' => HasilKirim::gagal('Batas kirim per menit tercapai.'), 'device' => null, 'tertahan' => true];
        }

        return ['hasil' => $hasil, 'device' => null, 'tertahan' => false]; // semua perangkat gagal: hasil terakhir
    }
}
