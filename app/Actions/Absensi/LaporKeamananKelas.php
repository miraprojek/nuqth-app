<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiran;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLaporanKeamanan;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\LaporanKeamananKelas;
use App\Support\AksesUnit;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Petugas keamanan/piket melaporkan santri yang tidak ada di kelas (SPEC §6.4 Keamanan Kelas). R1.
 * Pelapor tidak harus pengampu kelas itu, cukup di unit yang sama.
 *
 * Input: kelas_id, jadwal_id?, tanggal (≤ hari ini), jam (H:i), catatan?, santri[] {santri_id, keterangan?}.
 */
final class LaporKeamananKelas extends Action
{
    use MencatatKehadiran;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Lapor keamanan kelas';
    }

    public function permission(): string
    {
        return 'keamanan_kelas.lapor';
    }

    public function prepare(array $input): array
    {
        $input['tanggal'] ??= CarbonImmutable::today()->toDateString();
        $input['jam'] ??= now()->format('H:i');

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $unitId = Kelas::query()->withoutGlobalScopes()->whereKey(self::id($input, 'kelas_id'))->value('unit_id');

        return $unitId === null || AksesUnit::boleh($actor, (int) $unitId);
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', 'exists:kelas,id'],
            'jadwal_id' => ['nullable', 'integer', 'exists:jadwal,id'],
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'jam' => ['required', 'date_format:H:i'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'santri' => ['required', 'array', 'min:1', 'max:60'],
            'santri.*.santri_id' => ['required', 'integer', 'distinct'],
            'santri.*.keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail((int) $input['kelas_id']);

        if (isset($input['jadwal_id']) && Jadwal::query()->withoutGlobalScopes()->whereKey((int) $input['jadwal_id'])->value('kelas_id') !== $kelas->id) {
            throw ValidationException::withMessages(['jadwal_id' => 'Sesi tidak berada di kelas yang dilaporkan.']);
        }

        $this->pastikanAnggota($input['santri'], $this->anggotaKelas($kelas->id), $kelas->nama, 'santri');

        $laporan = LaporanKeamananKelas::query()->create([
            'unit_id' => $kelas->unit_id,
            'kelas_id' => $kelas->id,
            'jadwal_id' => $input['jadwal_id'] ?? null,
            'tanggal' => $input['tanggal'],
            'jam' => $input['jam'],
            'pelapor_id' => $actor->userId,
            'catatan' => ($input['catatan'] ?? null) ?: null,
            'status' => StatusLaporanKeamanan::Menunggu,
        ]);

        foreach ($input['santri'] as $s) {
            $laporan->santri()->create(['santri_id' => (int) $s['santri_id'], 'keterangan' => ($s['keterangan'] ?? null) ?: null]);
        }

        return ActionResult::ok(
            data: ['id' => $laporan->id, 'jumlah_santri' => count($input['santri'])],
            subject: $laporan,
            before: [],
            after: ['kelas_id' => $kelas->id, 'tanggal' => $input['tanggal'], 'jam' => $input['jam'], 'santri_ids' => array_column($input['santri'], 'santri_id')],
            message: 'Laporan keamanan kelas terkirim.',
        );
    }
}
