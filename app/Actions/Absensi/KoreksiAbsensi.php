<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiran;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AbsensiHarian;
use App\Models\AbsensiSesi;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Support\AksesUnit;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Koreksi atau susulan absensi (harian/sesi) untuk hari ini atau hari yang sudah lewat, wajib alasan,
 * tercatat di audit (D-034). R2: memengaruhi rekap & laporan ke wali.
 *
 * Input: jenis (harian|sesi), kelas_id (harian) / jadwal_id (sesi), tanggal, alasan, entri[].
 */
final class KoreksiAbsensi extends Action
{
    use MencatatKehadiran;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Koreksi absensi';
    }

    public function permission(): string
    {
        return 'absensi.koreksi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $kelasId = ($input['jenis'] ?? null) === 'sesi'
            ? Jadwal::query()->withoutGlobalScopes()->whereKey(self::id($input, 'jadwal_id'))->value('kelas_id')
            : self::id($input, 'kelas_id');

        $unitId = is_numeric($kelasId) ? Kelas::query()->withoutGlobalScopes()->whereKey((int) $kelasId)->value('unit_id') : null;

        return $unitId === null || AksesUnit::boleh($actor, (int) $unitId);
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in(['harian', 'sesi'])],
            'kelas_id' => ['exclude_unless:jenis,harian', 'required', 'integer', 'exists:kelas,id'],
            'jadwal_id' => ['exclude_unless:jenis,sesi', 'required', 'integer', 'exists:jadwal,id'],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
            ...$this->aturanEntri(),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tanggal = CarbonImmutable::parse((string) $input['tanggal']);

        if ($tanggal->greaterThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['tanggal' => 'Absensi untuk hari yang belum terjadi tidak dapat dicatat.']);
        }

        if ($input['jenis'] === 'sesi') {
            $jadwal = Jadwal::query()->withoutGlobalScopes()->findOrFail((int) $input['jadwal_id']);
            $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($jadwal->kelas_id);
            $this->pastikanHariJadwal($jadwal, $tanggal);
        } else {
            $jadwal = null;
            $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail((int) $input['kelas_id']);
        }

        $this->pastikanHariEfektif($tanggal, $kelas->unit_id);
        $this->pastikanAnggota($input['entri'], $this->anggotaKelas($kelas->id, utamaSaja: $jadwal === null), $kelas->nama);

        $hasil = $jadwal === null
            ? $this->simpanEntri(AbsensiHarian::class, ['tanggal' => $tanggal->toDateString()], ['unit_id' => $kelas->unit_id, 'kelas_id' => $kelas->id], $input['entri'], $actor)
            : $this->simpanEntri(AbsensiSesi::class, ['jadwal_id' => $jadwal->id, 'tanggal' => $tanggal->toDateString()], ['kelas_id' => $kelas->id], $input['entri'], $actor);

        $judul = ($jadwal === null ? 'Koreksi absensi harian' : 'Koreksi absensi sesi')." kelas {$kelas->nama}";

        return $this->hasilAbsensi($hasil, $jadwal ?? $kelas, $tanggal, $judul, ['jenis' => $input['jenis'], 'alasan' => $input['alasan']]);
    }
}
