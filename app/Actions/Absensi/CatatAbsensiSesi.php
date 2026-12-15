<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiran;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AbsensiSesi;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Support\Notifikasi\Peristiwa;
use Carbon\CarbonImmutable;

/**
 * Absensi per sesi/jam pelajaran oleh ustadz, manual atau pindai QR kartu (SPEC §6.4). R1.
 *
 * Input: jadwal_id, tanggal (hari ini), entri[] {santri_id, status, metode?: manual|qr, keterangan?, bukti?}.
 * Hanya pengampu sesi, ustadz pengganti yang ditugaskan, atau staf seunit.
 */
final class CatatAbsensiSesi extends Action
{
    use MencatatKehadiran;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat absensi sesi';
    }

    public function permission(): string
    {
        return 'absensi.catat_sesi';
    }

    public function prepare(array $input): array
    {
        $input['tanggal'] ??= CarbonImmutable::today()->toDateString();

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehSesi($actor, Jadwal::query()->withoutGlobalScopes()->find(self::id($input, 'jadwal_id')), self::tanggalInput($input));
    }

    public function rules(array $input): array
    {
        return ['jadwal_id' => ['required', 'integer', 'exists:jadwal,id'], ...$this->aturanEntri()];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = Jadwal::query()->withoutGlobalScopes()->findOrFail((int) $input['jadwal_id']);
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($jadwal->kelas_id);
        $tanggal = CarbonImmutable::parse((string) $input['tanggal']);

        $this->pastikanHariIni($actor, $tanggal);
        $this->pastikanHariJadwal($jadwal, $tanggal);
        $this->pastikanHariEfektif($tanggal, $kelas->unit_id);
        $this->pastikanAnggota($input['entri'], $this->anggotaKelas($kelas->id), $kelas->nama);

        $hasil = $this->simpanEntri(
            AbsensiSesi::class,
            ['jadwal_id' => $jadwal->id, 'tanggal' => $tanggal->toDateString()],
            ['kelas_id' => $kelas->id],
            $input['entri'],
            $actor,
        );

        Peristiwa::absensi('absensi_sesi', $input['entri'], $tanggal->toDateString(), $jadwal->mapelKelas->mapel->nama);

        return $this->hasilAbsensi($hasil, $jadwal, $tanggal, "Absensi sesi kelas {$kelas->nama}");
    }
}
