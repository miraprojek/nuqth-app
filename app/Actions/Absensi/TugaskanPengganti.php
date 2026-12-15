<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiran;
use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPegawai;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\PenugasanPengganti;
use App\Queries\BentrokJadwal;
use App\Support\AksesUnit;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Menugaskan ustadz pengganti untuk sesi kelas kosong pada satu tanggal (SPEC §6.4). R2.
 * Pengganti mendapat akses absen & jurnal hanya untuk sesi itu. Penugasan ulang mengganti yang lama.
 *
 * Input: jadwal_id, tanggal (hari ini atau nanti), pegawai_pengganti_id, alasan.
 */
final class TugaskanPengganti extends Action
{
    use MencatatKehadiran, MengubahModel;

    public function __construct(private readonly BentrokJadwal $bentrok) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tugaskan '.mb_strtolower(istilah('ustadz')).' pengganti';
    }

    public function permission(): string
    {
        return 'piket.pengganti';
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

        $kelasId = Jadwal::query()->withoutGlobalScopes()->whereKey(self::id($input, 'jadwal_id'))->value('kelas_id');
        $unitId = is_numeric($kelasId) ? Kelas::query()->withoutGlobalScopes()->whereKey((int) $kelasId)->value('unit_id') : null;

        return $unitId === null || AksesUnit::boleh($actor, (int) $unitId);
    }

    public function rules(array $input): array
    {
        return [
            'jadwal_id' => ['required', 'integer', 'exists:jadwal,id'],
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'pegawai_pengganti_id' => ['required', 'integer', 'exists:pegawai,id'],
            'alasan' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = Jadwal::query()->withoutGlobalScopes()->findOrFail((int) $input['jadwal_id']);
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($jadwal->kelas_id);
        $tanggal = CarbonImmutable::parse((string) $input['tanggal']);
        $pengganti = Pegawai::query()->withoutGlobalScopes()->with('user')->findOrFail((int) $input['pegawai_pengganti_id']);
        $pengampuId = $jadwal->mapelKelas()->withoutGlobalScopes()->value('pegawai_id');
        $pengampuId = is_numeric($pengampuId) ? (int) $pengampuId : null;

        $this->pastikanHariJadwal($jadwal, $tanggal);
        $this->pastikanHariEfektif($tanggal, $kelas->unit_id);

        if (! $pengganti->is_aktif || $pengganti->jenis !== JenisPegawai::Ustadz) {
            throw ValidationException::withMessages(['pegawai_pengganti_id' => 'Pengganti harus '.mb_strtolower(istilah('ustadz')).' yang aktif.']);
        }

        if ($pengganti->id === $pengampuId) {
            throw ValidationException::withMessages(['pegawai_pengganti_id' => 'Pengganti tidak boleh pengampu sesi itu sendiri.']);
        }

        $this->pastikanTidakBentrok($jadwal, $kelas, $pengganti, $tanggal);

        $lama = PenugasanPengganti::query()->withoutGlobalScopes()->where('jadwal_id', $jadwal->id)->whereDate('tanggal', $tanggal->toDateString())->first();
        $data = [
            'jadwal_id' => $jadwal->id,
            'kelas_id' => $kelas->id,
            'tanggal' => $tanggal->toDateString(),
            'pegawai_asal_id' => $pengampuId,
            'pegawai_pengganti_id' => $pengganti->id,
            'alasan' => trim((string) $input['alasan']),
        ];

        if ($lama === null) {
            $penugasan = PenugasanPengganti::query()->create([...$data, 'ditugaskan_oleh' => $actor->userId]);
            $before = [];
            $after = $this->nilaiModel($penugasan, PenugasanPengganti::KOLOM);
        } else {
            $penugasan = $lama;
            if ($lama->trashed()) {
                $lama->restore();
            }
            [$before, $after] = $this->ubahModel($lama, [...$data, 'ditugaskan_oleh' => $actor->userId]);
        }

        return ActionResult::ok(
            data: ['id' => $penugasan->id, 'pengganti' => $pengganti->nama()],
            subject: $penugasan,
            before: $before,
            after: $after,
            message: "{$pengganti->nama()} ditugaskan menggantikan di kelas {$kelas->nama}.",
        );
    }

    /** Pengganti tidak sedang mengajar sesi lain atau menggantikan sesi lain pada jam yang beririsan. */
    private function pastikanTidakBentrok(Jadwal $jadwal, Kelas $kelas, Pegawai $pengganti, CarbonImmutable $tanggal): void
    {
        $jam = JamPelajaran::query()->withoutGlobalScopes()->withTrashed()->findOrFail($jadwal->jam_pelajaran_id);

        $mengajar = collect($this->bentrok->cari($kelas, $jadwal->hari->value, $jam, $pengganti->id, null, $jadwal->id))
            ->first(fn (array $b): bool => $b['jenis'] === 'ustadz');

        if ($mengajar !== null) {
            throw ValidationException::withMessages(['pegawai_pengganti_id' => $mengajar['pesan']]);
        }

        $lain = PenugasanPengganti::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('pegawai_pengganti_id', $pengganti->id)
            ->whereDate('tanggal', $tanggal->toDateString())
            ->where('jadwal_id', '!=', $jadwal->id)
            ->whereHas('jadwal', fn ($q) => $q->withoutGlobalScopes()->whereHas('jamPelajaran', fn ($j) => $j->withoutGlobalScopes()
                ->where('mulai', '<', $jam->selesai)->where('selesai', '>', $jam->mulai)))
            ->exists();

        if ($lain) {
            throw ValidationException::withMessages(['pegawai_pengganti_id' => "{$pengganti->nama()} sudah menggantikan sesi lain pada jam itu."]);
        }
    }
}
