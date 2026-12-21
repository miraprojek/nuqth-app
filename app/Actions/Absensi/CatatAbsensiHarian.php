<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiran;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AbsensiHarian;
use App\Models\Kelas;
use App\Support\AksesUnit;
use App\Support\Notifikasi\Peristiwa;
use Carbon\CarbonImmutable;

/**
 * Absensi harian satu kelas sekaligus (SPEC §6.4, "sekali sehari per kelas"). R1.
 *
 * Input: kelas_id, tanggal (Y-m-d, hari ini), entri[] {santri_id, status, keterangan?, bukti?}.
 * Ustadz/wali kelas hanya untuk kelas perwaliannya; hari libur ditolak; hari lampau → KoreksiAbsensi.
 */
final class CatatAbsensiHarian extends Action
{
    use MencatatKehadiran;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat absensi harian';
    }

    public function permission(): string
    {
        return 'absensi.catat_harian';
    }

    public function prepare(array $input): array
    {
        $input['tanggal'] ??= CarbonImmutable::today()->toDateString();

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $kelas = Kelas::query()->withoutGlobalScopes()->find(self::id($input, 'kelas_id'));

        if ($kelas === null) {
            return true;
        }

        // Dibatasi per kelas (wali kelas): hanya kelas perwaliannya sendiri.
        if (! $this->aksesSeluruhUnit($actor)) {
            return AksesUnit::boleh($actor, $kelas->unit_id) && $kelas->wali_kelas_id !== null && $kelas->wali_kelas_id === $this->pegawaiActor($actor);
        }

        return $this->bolehKelas($actor, $kelas);
    }

    public function rules(array $input): array
    {
        return ['kelas_id' => ['required', 'integer', 'exists:kelas,id'], ...$this->aturanEntri()];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail((int) $input['kelas_id']);
        $tanggal = CarbonImmutable::parse((string) $input['tanggal']);

        $this->pastikanHariIni($actor, $tanggal);
        $this->pastikanHariEfektif($tanggal, $kelas->unit_id);
        $this->pastikanAnggota($input['entri'], $this->anggotaKelas($kelas->id, utamaSaja: true), $kelas->nama);

        $hasil = $this->simpanEntri(
            AbsensiHarian::class,
            ['tanggal' => $tanggal->toDateString()],
            ['unit_id' => $kelas->unit_id, 'kelas_id' => $kelas->id],
            $input['entri'],
            $actor,
        );

        Peristiwa::absensi('absensi_harian', $input['entri'], $tanggal->toDateString());

        return $this->hasilAbsensi($hasil, $kelas, $tanggal, "Absensi harian kelas {$kelas->nama}");
    }
}
