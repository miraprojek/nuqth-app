<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\WaDevice;
use App\Support\Masker;
use App\Support\Telepon;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah perangkat WhatsApp pengirim (D-094). API key disimpan terenkripsi dan tidak pernah ditampilkan ulang;
 * kosongkan saat mengubah = kunci lama dipertahankan. R3: kredensial integrasi (tidak untuk AI agent).
 *
 * Input: wa_device_id?, nama, peran (broadcast|otp), driver (log|gateway|fonnte), url?, api_key?, nomor?, urutan, batas_per_menit, aktif
 */
final class SimpanPerangkatWa extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Simpan perangkat WhatsApp';
    }

    public function permission(): string
    {
        return 'notifikasi.kelola';
    }

    public function prepare(array $input): array
    {
        if (array_key_exists('nomor', $input)) {
            $input['nomor'] = Telepon::untukValidasi($input['nomor']);
        }

        return $input;
    }

    public function rules(array $input): array
    {
        $baru = ! isset($input['wa_device_id']);
        $butuhKunci = $baru && in_array($input['driver'] ?? null, ['gateway', 'fonnte'], true);

        return [
            'wa_device_id' => ['nullable', 'integer', 'exists:wa_devices,id'],
            'nama' => ['required', 'string', 'max:100'],
            'peran' => ['required', Rule::in(['broadcast', 'otp'])],
            'driver' => ['required', Rule::in(['log', 'gateway', 'fonnte'])],
            'url' => [Rule::requiredIf(($input['driver'] ?? null) === 'gateway'), 'nullable', 'url:https,http', 'max:255'],
            'api_key' => [$butuhKunci ? 'required' : 'nullable', 'string', 'max:500'],
            'nomor' => ['nullable', 'string', 'regex:'.Telepon::POLA],
            'urutan' => ['required', 'integer', 'between:1,9'],
            'batas_per_menit' => ['required', 'integer', 'between:1,600'],
            'aktif' => ['required', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $device = isset($input['wa_device_id']) ? WaDevice::query()->findOrFail((int) $input['wa_device_id']) : new WaDevice;
        $sebelum = $device->exists ? $device->only(['nama', 'peran', 'driver', 'url', 'nomor', 'urutan', 'batas_per_menit', 'aktif']) : [];

        $device->fill(array_intersect_key($input, array_flip(['nama', 'peran', 'driver', 'url', 'nomor', 'urutan', 'batas_per_menit', 'aktif'])));

        if (filled($input['api_key'] ?? null)) {
            $device->api_key = (string) $input['api_key'];
        }

        $kunciDiganti = $device->isDirty('api_key');
        $device->save();
        $sesudah = $device->only(['nama', 'peran', 'driver', 'url', 'nomor', 'urutan', 'batas_per_menit', 'aktif']) + ($kunciDiganti ? ['api_key_diganti' => true] : []);

        $samarkan = fn (array $nilai): array => isset($nilai['nomor']) ? [...$nilai, 'nomor' => Masker::phone((string) $nilai['nomor'])] : $nilai;

        return ActionResult::ok(data: ['id' => $device->id], subject: $device, before: $samarkan($sebelum), after: $samarkan($sesudah),
            message: "Perangkat WhatsApp {$device->nama} disimpan.");
    }
}
