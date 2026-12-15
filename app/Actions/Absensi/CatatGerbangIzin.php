<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPersetujuanData;
use App\Enums\StatusIzinSantri;
use App\Models\IzinSantri;
use App\Queries\PersetujuanBerlaku;
use App\Support\Notifikasi\Peristiwa;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Petugas mencatat santri keluar (izin disetujui) dan kembali, dengan GPS opsional (SPEC §6.4). R1.
 * Koordinat hanya disimpan bila wali memberi persetujuan GPS (SPEC §14 UU PDP, D-043).
 * Kembali melewati rencana + toleransi ditandai terlambat.
 *
 * Input: izin_id, aksi (keluar|kembali), lat?, lng?.
 */
final class CatatGerbangIzin extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat keluar/kembali '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'izin_santri.gerbang';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, IzinSantri::class, self::id($input, 'izin_id'));
    }

    public function rules(array $input): array
    {
        return [
            'izin_id' => ['required', 'integer', 'exists:izin_santri,id'],
            'aksi' => ['required', Rule::in(['keluar', 'kembali'])],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $izin = IzinSantri::query()->withoutGlobalScopes()->with('santri')->findOrFail((int) $input['izin_id']);
        $keluar = $input['aksi'] === 'keluar';
        $syarat = $keluar ? StatusIzinSantri::Disetujui : StatusIzinSantri::Keluar;

        if ($izin->status !== $syarat) {
            throw ValidationException::withMessages(['aksi' => $keluar
                ? 'Hanya izin yang sudah disetujui yang bisa dicatat keluar.'
                : 'Hanya '.mb_strtolower(istilah('santri')).' yang tercatat keluar yang bisa dicatat kembali.']);
        }

        $peringatanGps = [];

        if ((isset($input['lat']) || isset($input['lng'])) && ! app(PersetujuanBerlaku::class)->boleh($izin->santri_id, JenisPersetujuanData::Gps)) {
            $input['lat'] = $input['lng'] = null;
            $peringatanGps[] = 'Lokasi tidak disimpan: belum ada persetujuan '.mb_strtolower(istilah('wali')).' untuk GPS.';
        }

        $data = $keluar
            ? ['status' => StatusIzinSantri::Keluar, 'aktual_keluar' => now(), 'petugas_keluar_id' => $actor->userId, 'lat_keluar' => $input['lat'] ?? null, 'lng_keluar' => $input['lng'] ?? null]
            : ['status' => StatusIzinSantri::Kembali, 'aktual_kembali' => now(), 'petugas_kembali_id' => $actor->userId, 'lat_kembali' => $input['lat'] ?? null, 'lng_kembali' => $input['lng'] ?? null];

        [$before, $after] = $this->ubahModel($izin, $data);
        Peristiwa::izin($izin, $keluar);

        $terlambat = $izin->menitTerlambat();
        $peringatan = [...(! $keluar && $terlambat > 0 ? ["{$izin->santri->nama} terlambat kembali {$terlambat} menit."] : []), ...$peringatanGps];

        return ActionResult::ok(
            data: ['id' => $izin->id, 'status' => $izin->status->value, 'terlambat_menit' => $terlambat],
            subject: $izin,
            before: $before,
            after: [...$after, 'terlambat_menit' => $terlambat],
            warnings: $peringatan,
            message: $keluar ? "{$izin->santri->nama} tercatat keluar." : "{$izin->santri->nama} tercatat kembali.",
        );
    }
}
