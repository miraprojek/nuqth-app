<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiran;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeAbsen;
use App\Enums\StatusKehadiran;
use App\Models\AbsensiSesi;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Queries\KartuSantri;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Satu pindaian QR kartu santri langsung dicatat Hadir di sesi (untuk pemindai USB/perangkat; SPEC §6.4). R1.
 *
 * Input: jadwal_id, tanggal (hari ini), kode (isi QR `NUQTH:S:<uuid>`). Pindai ganda tidak mengubah apa pun.
 */
final class ScanKartuSesi extends Action
{
    use MencatatKehadiran;

    public function __construct(private readonly KartuSantri $kartu) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Pindai kartu santri di sesi';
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
        return [
            'jadwal_id' => ['required', 'integer', 'exists:jadwal,id'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'kode' => ['required', 'string', 'max:100'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = Jadwal::query()->withoutGlobalScopes()->findOrFail((int) $input['jadwal_id']);
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($jadwal->kelas_id);
        $tanggal = CarbonImmutable::parse((string) $input['tanggal']);

        $this->pastikanHariIni($actor, $tanggal);
        $this->pastikanHariJadwal($jadwal, $tanggal);
        $this->pastikanHariEfektif($tanggal, $kelas->unit_id);

        if (KartuSantri::uuid((string) $input['kode']) === null) {
            throw ValidationException::withMessages(['kode' => 'QR ini bukan kartu '.istilah('santri').' NUQTH.']);
        }

        $santri = $this->kartu->diKelas((string) $input['kode'], $kelas->id);

        if ($santri === null) {
            throw ValidationException::withMessages(['kode' => 'Kartu tidak dikenal atau pemiliknya bukan anggota kelas '.$kelas->nama.'.']);
        }

        $sudah = AbsensiSesi::query()->withoutGlobalScopes()
            ->where('jadwal_id', $jadwal->id)->whereDate('tanggal', $tanggal->toDateString())->where('santri_id', $santri->id)
            ->where('status', StatusKehadiran::Hadir->value)->exists();

        if ($sudah) {
            return ActionResult::ok(
                data: ['santri_id' => $santri->id, 'nama' => $santri->nama, 'sudah_tercatat' => true],
                before: [],
                after: [],
                warnings: ["{$santri->nama} sudah tercatat hadir."],
                message: "{$santri->nama} sudah tercatat hadir.",
            );
        }

        $this->simpanEntri(
            AbsensiSesi::class,
            ['jadwal_id' => $jadwal->id, 'tanggal' => $tanggal->toDateString()],
            ['kelas_id' => $kelas->id],
            [['santri_id' => $santri->id, 'status' => StatusKehadiran::Hadir->value, 'metode' => MetodeAbsen::Qr->value]],
            $actor,
        );

        return ActionResult::ok(
            data: ['santri_id' => $santri->id, 'nama' => $santri->nama, 'sudah_tercatat' => false],
            subject: $jadwal,
            before: [],
            after: ['tanggal' => $tanggal->toDateString(), 'santri_id' => $santri->id, 'status' => 'hadir', 'metode' => 'qr'],
            message: "{$santri->nama} hadir.",
        );
    }
}
