<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KebiasaanHarian;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Support\Carbon;

/** Ringkasan 7 Kebiasaan Anak Indonesia Hebat hari ini ke wali (jenis `kebiasaan_harian`, bawaan kanal in-app/push). R1. Input: tanggal? */
final class KirimRingkasanKebiasaan extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim ringkasan kebiasaan harian';
    }

    public function permission(): string
    {
        return 'notifikasi.kelola';
    }

    public function rules(array $input): array
    {
        return ['tanggal' => ['nullable', 'date_format:Y-m-d']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $hari = Carbon::parse($input['tanggal'] ?? today()->toDateString());
        $antre = 0;

        KebiasaanHarian::query()->withoutGlobalScopes()->with('santri')->whereDate('tanggal', $hari->toDateString())
            ->chunkById(200, function ($baris) use ($hari, &$antre): void {
                foreach ($baris as $k) {
                    $antre += $this->notifikasi->kirim('kebiasaan_harian', Penerima::waliSantri($k->santri), [
                        'nama_santri' => $k->santri->nama, 'tanggal' => $hari->format('d/m/Y'), 'ringkasan' => "{$k->skor} dari 7 kebiasaan terlaksana",
                    ], ['kunci' => "kebiasaan:{$k->id}"]);
                }
            });

        return $antre === 0
            ? ActionResult::ok(data: ['antre' => 0], before: [], after: [], message: 'Tidak ada ringkasan kebiasaan untuk dikirim.')
            : ActionResult::ok(data: ['antre' => $antre], before: [], after: ['ringkasan' => $antre], message: "{$antre} ringkasan kebiasaan diantrekan.");
    }
}
