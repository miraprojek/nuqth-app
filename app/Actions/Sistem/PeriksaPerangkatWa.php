<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Integrations\WhatsApp\WhatsAppManager;
use App\Models\WaDevice;

/** Cek status koneksi perangkat WhatsApp ke penyedia; hasil disimpan sebagai status terakhir. R1. Input: wa_device_id */
final class PeriksaPerangkatWa extends Action
{
    public function __construct(private readonly WhatsAppManager $wa) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Periksa perangkat WhatsApp';
    }

    public function permission(): string
    {
        return 'notifikasi.kelola';
    }

    public function rules(array $input): array
    {
        return ['wa_device_id' => ['required', 'integer', 'exists:wa_devices,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $device = WaDevice::query()->findOrFail((int) $input['wa_device_id']);
        $status = $this->wa->driver($device)->status();
        $sebelum = ['status_terakhir' => $device->status_terakhir];
        $device->forceFill(['status_terakhir' => mb_substr(($status->terhubung ? '✔ ' : '✖ ').$status->keterangan, 0, 255), 'diperiksa_pada' => now()])->save();

        return ActionResult::ok(data: ['terhubung' => $status->terhubung, 'keterangan' => $status->keterangan], subject: $device,
            before: $sebelum, after: ['status_terakhir' => $device->status_terakhir], message: $status->keterangan);
    }
}
