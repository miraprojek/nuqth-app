<?php

namespace App\Actions\Absensi\Concerns;

use App\Agent\Actor;
use App\Enums\HasilPerangkat;
use App\Enums\MetodeAbsen;
use App\Enums\ModePerangkat;
use App\Enums\StatusAbsenPegawai;
use App\Enums\StatusKehadiran;
use App\Enums\TujuanAbsenWajah;
use App\Models\AbsensiHarian;
use App\Models\AbsensiPegawai;
use App\Models\KedatanganSantri;
use App\Models\Pegawai;
use App\Models\PerangkatAbsen;
use App\Models\Santri;
use App\Queries\HariEfektif;
use App\Queries\KedatanganLibur;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Kehadiran yang dicatat otomatis oleh perangkat (tempel RFID, kiosk wajah) atau absen wajah mandiri
 * (SPEC §6.4, D-044). Tidak pernah menimpa catatan manual: bila sudah tercatat, hasilnya `sudah_tercatat`.
 *
 * @phpstan-type Hasil array{hasil: HasilPerangkat, pesan: string, ref: Model|null}
 */
trait MencatatKehadiranOtomatis
{
    /**
     * Terapkan mode perangkat untuk orang yang sudah dikenali.
     *
     * @return Hasil
     */
    protected function terapkanMode(PerangkatAbsen $perangkat, Santri|Pegawai $orang, MetodeAbsen $metode, CarbonImmutable $waktu, Actor $actor): array
    {
        if ($perangkat->mode === ModePerangkat::Pegawai) {
            return $orang instanceof Pegawai
                ? $this->absenPegawaiOtomatis($orang, $metode, $waktu, $actor)
                : self::hasil(HasilPerangkat::Ditolak, 'Kartu '.mb_strtolower(istilah('santri')).' tidak berlaku di perangkat pegawai.');
        }

        if (! $orang instanceof Santri) {
            return self::hasil(HasilPerangkat::Ditolak, 'Kartu pegawai tidak berlaku di perangkat '.mb_strtolower(istilah('santri')).'.');
        }

        if ($perangkat->unit_id !== null && $orang->unit_id !== $perangkat->unit_id) {
            return self::hasil(HasilPerangkat::Ditolak, "{$orang->nama} bukan ".mb_strtolower(istilah('santri')).' unit perangkat ini.');
        }

        return $perangkat->mode === ModePerangkat::Kedatangan
            ? $this->kedatanganOtomatis($orang, $metode, $waktu, $perangkat, $actor)
            : $this->absenHarianOtomatis($orang, $metode, $waktu, $actor);
    }

    /** @return Hasil */
    protected function absenHarianOtomatis(Santri $santri, MetodeAbsen $metode, CarbonImmutable $waktu, Actor $actor): array
    {
        if (! $santri->isAktif()) {
            return self::hasil(HasilPerangkat::Ditolak, "{$santri->nama} tidak berstatus aktif.");
        }

        if ($santri->kelas_id === null) {
            return self::hasil(HasilPerangkat::Ditolak, "{$santri->nama} belum ditempatkan di kelas.");
        }

        $alasan = app(HariEfektif::class)->alasanTidakEfektif($waktu, $santri->unit_id);

        if ($alasan !== null) {
            return self::hasil(HasilPerangkat::Ditolak, $alasan);
        }

        $tanggal = $waktu->toDateString();
        $ada = AbsensiHarian::query()->withoutGlobalScopes()->withTrashed()->where('santri_id', $santri->id)->whereDate('tanggal', $tanggal)->first();

        if ($ada !== null && ! $ada->trashed()) {
            return self::hasil(HasilPerangkat::SudahTercatat, "{$santri->nama} sudah tercatat {$ada->status->getLabel()} hari ini.", $ada);
        }

        $nilai = [
            'unit_id' => $santri->unit_id,
            'kelas_id' => $santri->kelas_id,
            'status' => StatusKehadiran::Hadir,
            'keterangan' => null,
            'metode' => $metode,
            'kanal' => $actor->channel->value,
            'dicatat_oleh' => $actor->userId,
        ];

        if ($ada !== null) {
            $ada->restore();
            $ada->fill($nilai)->save();
        } else {
            $ada = AbsensiHarian::query()->create([...$nilai, 'santri_id' => $santri->id, 'tanggal' => $tanggal]);
        }

        return self::hasil(HasilPerangkat::AbsenHarian, "{$santri->nama} hadir · {$waktu->format('H.i')}", $ada);
    }

    /** @return Hasil */
    protected function kedatanganOtomatis(Santri $santri, MetodeAbsen $metode, CarbonImmutable $waktu, ?PerangkatAbsen $perangkat, Actor $actor): array
    {
        $kueri = app(KedatanganLibur::class);
        $libur = $kueri->liburAktif($santri->unit_id, $waktu);

        if ($libur === null) {
            return self::hasil(HasilPerangkat::Ditolak, 'Tidak ada masa kedatangan setelah libur saat ini.');
        }

        $ada = KedatanganSantri::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('kalender_event_id', $libur->id)->first();

        if ($ada !== null) {
            return self::hasil(HasilPerangkat::SudahTercatat, "{$santri->nama} sudah tercatat datang {$ada->waktu_datang->format('d/m H.i')}.", $ada);
        }

        $terlambat = $kueri->terlambat($libur, $waktu);
        $baru = KedatanganSantri::query()->create([
            'santri_id' => $santri->id,
            'unit_id' => $santri->unit_id,
            'kalender_event_id' => $libur->id,
            'waktu_datang' => $waktu,
            'terlambat' => $terlambat,
            'metode' => $metode,
            'perangkat_id' => $perangkat?->id,
            'kanal' => $actor->channel->value,
            'dicatat_oleh' => $actor->userId,
        ]);

        return self::hasil(HasilPerangkat::Kedatangan, "{$santri->nama} datang · {$waktu->format('H.i')}".($terlambat ? ' (terlambat)' : ''), $baru);
    }

    /**
     * Absen masuk/pulang pegawai. Tujuan null = otomatis (belum masuk → masuk; sudah → pulang).
     *
     * @return Hasil
     */
    protected function absenPegawaiOtomatis(
        Pegawai $pegawai,
        MetodeAbsen $metode,
        CarbonImmutable $waktu,
        Actor $actor,
        ?TujuanAbsenWajah $tujuan = null,
        StatusAbsenPegawai $status = StatusAbsenPegawai::Hadir,
    ): array {
        $nama = $pegawai->nama();

        if (! $pegawai->is_aktif) {
            return self::hasil(HasilPerangkat::Ditolak, "{$nama} tidak aktif.");
        }

        $jam = $waktu->format('H:i');
        $baris = AbsensiPegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('pegawai_id', $pegawai->id)->whereDate('tanggal', $waktu->toDateString())->first();

        if ($baris === null) {
            if ($tujuan === TujuanAbsenWajah::Pulang) {
                // Pulang tanpa catatan masuk (mis. masuk tidak tercatat): tetap dicatat dengan jam pulang saja.
                $baris = $this->barisPegawaiBaru($pegawai, $waktu, $metode, $status, $actor, ['jam_pulang' => $jam]);

                return self::hasil(HasilPerangkat::PegawaiPulang, "{$nama} pulang · {$waktu->format('H.i')}", $baris);
            }

            $baris = $this->barisPegawaiBaru($pegawai, $waktu, $metode, $status, $actor, ['jam_masuk' => $jam]);

            return self::hasil(HasilPerangkat::PegawaiMasuk, "{$nama} masuk · {$waktu->format('H.i')}", $baris);
        }

        if (! in_array($baris->status, [StatusAbsenPegawai::Hadir, StatusAbsenPegawai::DinasLuar], true)) {
            return self::hasil(HasilPerangkat::SudahTercatat, "{$nama} tercatat {$baris->status->getLabel()} hari ini.", $baris);
        }

        if ($baris->jam_masuk === null && $tujuan !== TujuanAbsenWajah::Pulang) {
            $baris->fill(['jam_masuk' => $jam, 'dicatat_oleh' => $actor->userId])->save();

            return self::hasil(HasilPerangkat::PegawaiMasuk, "{$nama} masuk · {$waktu->format('H.i')}", $baris);
        }

        if ($tujuan === TujuanAbsenWajah::Masuk) {
            return self::hasil(HasilPerangkat::SudahTercatat, "{$nama} sudah absen masuk pukul ".substr((string) $baris->jam_masuk, 0, 5).'.', $baris);
        }

        $masuk = CarbonImmutable::parse($waktu->toDateString().' '.$baris->jam_masuk);
        $jeda = (int) pengaturan('absensi.jeda_tempel_detik', 60);

        if ($tujuan === null && $waktu->getTimestamp() - $masuk->getTimestamp() < $jeda) {
            return self::hasil(HasilPerangkat::SudahTercatat, "{$nama} baru saja absen masuk pukul {$masuk->format('H.i')}.", $baris);
        }

        $baris->fill(['jam_pulang' => $jam, 'dicatat_oleh' => $actor->userId])->save();

        return self::hasil(HasilPerangkat::PegawaiPulang, "{$nama} pulang · {$waktu->format('H.i')}", $baris);
    }

    /** Tujuan absen mandiri berikutnya: masuk bila belum ada jam masuk hari ini, selain itu pulang. */
    protected function tujuanBerikutnya(Pegawai $pegawai, CarbonImmutable $waktu): TujuanAbsenWajah
    {
        $jamMasuk = AbsensiPegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('pegawai_id', $pegawai->id)
            ->whereDate('tanggal', $waktu->toDateString())->value('jam_masuk');

        return $jamMasuk === null ? TujuanAbsenWajah::Masuk : TujuanAbsenWajah::Pulang;
    }

    /**
     * @param  array<string, mixed>  $jam
     */
    private function barisPegawaiBaru(Pegawai $pegawai, CarbonImmutable $waktu, MetodeAbsen $metode, StatusAbsenPegawai $status, Actor $actor, array $jam): AbsensiPegawai
    {
        return AbsensiPegawai::query()->create([
            'pegawai_id' => $pegawai->id,
            'unit_id' => $pegawai->unit_id,
            'tanggal' => $waktu->toDateString(),
            'status' => $status,
            'metode' => $metode,
            'kanal' => $actor->channel->value,
            'dicatat_oleh' => $actor->userId,
            ...$jam,
        ]);
    }

    /** @return Hasil */
    private static function hasil(HasilPerangkat $hasil, string $pesan, ?Model $ref = null): array
    {
        return ['hasil' => $hasil, 'pesan' => $pesan, 'ref' => $ref];
    }
}
