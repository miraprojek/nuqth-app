<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiran;
use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\Kelas;
use App\Queries\SesiMengajar;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Jurnal mengajar per sesi: materi & catatan (SPEC §6.4). R1. Jurnal yang sudah diverifikasi terkunci.
 *
 * Input: jadwal_id, tanggal (hari ini; sistem boleh lampau), materi, catatan?, pegawai_id? (hanya staf/sistem).
 */
final class IsiJurnalMengajar extends Action
{
    use MencatatKehadiran, MengubahModel;

    public function __construct(private readonly SesiMengajar $sesi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi jurnal mengajar';
    }

    public function permission(): string
    {
        return 'jurnal.isi';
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
            'materi' => ['required', 'string', 'min:3', 'max:500'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'pegawai_id' => ['nullable', 'integer', 'exists:pegawai,id'],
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

        $penugasan = $this->sesi->penugasan($jadwal, $tanggal);
        $pengampu = $jadwal->mapelKelas()->withoutGlobalScopes()->value('pegawai_id');

        // Yang mengajar: pegawai pengisi (ustadz), atau pilihan staf, atau pengganti/pengampu.
        $pegawaiId = $this->pegawaiActor($actor);

        if ($this->aksesSeluruhUnit($actor) && isset($input['pegawai_id'])) {
            $pegawaiId = (int) $input['pegawai_id'];
        } elseif ($pegawaiId === null || ! $this->sesi->boleh($pegawaiId, $jadwal, $tanggal)) {
            $pegawaiId = $penugasan->pegawai_pengganti_id ?? (is_numeric($pengampu) ? (int) $pengampu : null);
        }

        $jurnal = JurnalMengajar::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('jadwal_id', $jadwal->id)->whereDate('tanggal', $tanggal->toDateString())->first();

        if ($jurnal?->sudahDiverifikasi()) {
            throw ValidationException::withMessages(['materi' => 'Jurnal sudah diverifikasi dan tidak dapat diubah.']);
        }

        $data = [
            'jadwal_id' => $jadwal->id,
            'kelas_id' => $kelas->id,
            'tanggal' => $tanggal->toDateString(),
            'pegawai_id' => $pegawaiId,
            'penugasan_pengganti_id' => $penugasan !== null && $penugasan->pegawai_pengganti_id === $pegawaiId ? $penugasan->id : null,
            'materi' => trim((string) $input['materi']),
            'catatan' => ($input['catatan'] ?? null) ?: null,
        ];

        if ($jurnal === null) {
            $jurnal = JurnalMengajar::query()->create([...$data, 'kanal' => $actor->channel->value]);

            return ActionResult::ok(
                data: ['id' => $jurnal->id],
                subject: $jurnal,
                before: [],
                after: $this->nilaiModel($jurnal, JurnalMengajar::KOLOM),
                message: 'Jurnal mengajar tersimpan.',
            );
        }

        [$before, $after] = $this->ubahModel($jurnal, $data);

        return ActionResult::ok(
            data: ['id' => $jurnal->id],
            subject: $after === [] ? null : $jurnal,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
            message: 'Jurnal mengajar tersimpan.',
        );
    }
}
