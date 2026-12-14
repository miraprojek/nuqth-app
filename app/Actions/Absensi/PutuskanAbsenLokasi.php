<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiranOtomatis;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\HasilPerangkat;
use App\Enums\JenisOrang;
use App\Enums\MetodeAbsen;
use App\Enums\StatusAbsenPegawai;
use App\Enums\StatusPersetujuanAbsen;
use App\Models\AbsensiWajah;
use App\Models\Pegawai;
use App\Support\AksesKelas;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Antrean persetujuan absen di luar geofence / curiga fake GPS (SPEC §6.4). R2.
 * Disetujui → absensi pegawai tercatat (di luar geofence = Dinas luar, di dalam tapi curiga = Hadir).
 * Tidak boleh memutuskan absen sendiri.
 *
 * Input: absensi_wajah_id, keputusan (setujui|tolak), alasan (wajib bila tolak).
 */
final class PutuskanAbsenLokasi extends Action
{
    use CakupanUnit, MencatatKehadiranOtomatis;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Putuskan absen di luar geofence';
    }

    public function permission(): string
    {
        return 'absensi_wajah.putuskan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $absen = AbsensiWajah::query()->withoutGlobalScopes()->find(self::id($input, 'absensi_wajah_id'));

        if ($absen === null) {
            return true;
        }

        $milikSendiri = $absen->person_type === JenisOrang::Pegawai && $actor->userId !== null
            && AksesKelas::pegawaiId($actor->userId) === $absen->person_id;

        return ! $milikSendiri && ($absen->unit_id === null || $this->bolehUnitTarget($actor, AbsensiWajah::class, $absen->id));
    }

    public function rules(array $input): array
    {
        return [
            'absensi_wajah_id' => ['required', 'integer', 'exists:absensi_wajah,id'],
            'keputusan' => ['required', Rule::in(['setujui', 'tolak'])],
            'alasan' => ['nullable', 'required_if:keputusan,tolak', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $absen = AbsensiWajah::query()->withoutGlobalScopes()->whereNull('deleted_at')->findOrFail((int) $input['absensi_wajah_id']);

        if ($absen->status_persetujuan !== StatusPersetujuanAbsen::Menunggu) {
            throw ValidationException::withMessages(['absensi_wajah_id' => 'Absen ini sudah diputuskan ('.$absen->status_persetujuan->getLabel().').']);
        }

        if ($absen->person_type !== JenisOrang::Pegawai) {
            throw ValidationException::withMessages(['absensi_wajah_id' => 'Persetujuan absen lokasi '.mb_strtolower(istilah('santri')).' belum didukung.']);
        }

        $setujui = $input['keputusan'] === 'setujui';
        $nilai = [
            'status_persetujuan' => $setujui ? StatusPersetujuanAbsen::Disetujui : StatusPersetujuanAbsen::Ditolak,
            'diputuskan_oleh' => $actor->userId,
            'diputuskan_pada' => now(),
            'alasan_tolak' => $setujui ? null : (string) $input['alasan'],
        ];
        $pesan = 'Absen ditolak.';

        if ($setujui) {
            $pegawai = Pegawai::query()->withoutGlobalScopes()->with('user')->findOrFail($absen->person_id);
            $hasil = $this->absenPegawaiOtomatis(
                $pegawai,
                MetodeAbsen::Wajah,
                CarbonImmutable::instance($absen->waktu),
                $actor,
                $absen->tujuan,
                $absen->di_geofence === false ? StatusAbsenPegawai::DinasLuar : StatusAbsenPegawai::Hadir,
            );

            if (! in_array($hasil['hasil'], [HasilPerangkat::PegawaiMasuk, HasilPerangkat::PegawaiPulang], true)) {
                throw ValidationException::withMessages(['absensi_wajah_id' => $hasil['pesan']]);
            }

            $nilai['absensi_pegawai_id'] = $hasil['ref']?->getKey();
            $pesan = 'Absen disetujui: '.$hasil['pesan'];
        }

        $sebelum = $absen->status_persetujuan->value;
        $absen->fill($nilai)->save();

        return ActionResult::ok(
            data: ['id' => $absen->id, 'status' => $absen->status_persetujuan->value],
            subject: $absen,
            before: ['status_persetujuan' => $sebelum],
            after: array_filter([
                'status_persetujuan' => $absen->status_persetujuan->value,
                'alasan_tolak' => $absen->alasan_tolak,
                'absensi_pegawai_id' => $absen->absensi_pegawai_id,
            ], fn (mixed $v): bool => $v !== null),
            message: $pesan,
        );
    }
}
