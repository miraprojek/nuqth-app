<?php

namespace App\Actions\Kepegawaian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusAbsenPegawai;
use App\Models\AbsensiPegawai;
use App\Models\Pegawai;
use App\Support\AksesUnit;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Absensi ustadz/tendik manual per tanggal, banyak pegawai sekaligus (SPEC §6.4 Absensi Pegawai). R2:
 * rekapnya dipakai untuk honor (Fase 7). Wajah/lokasi/RFID menyusul di Fase 3B.
 *
 * Input: tanggal (≤ hari ini), entri[] {pegawai_id, status, jam_masuk?, jam_pulang?, keterangan?}.
 */
final class CatatAbsensiPegawai extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Catat absensi pegawai';
    }

    public function permission(): string
    {
        return 'absensi_pegawai.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $ids = array_filter(array_map(fn (mixed $e): mixed => is_array($e) ? ($e['pegawai_id'] ?? null) : null, (array) ($input['entri'] ?? [])), 'is_numeric');
        $units = Pegawai::query()->withoutGlobalScopes()->whereIn('id', $ids)->pluck('unit_id');

        // Pegawai tanpa unit (lintas unit) boleh dicatat siapa pun yang berizin.
        return $units->every(fn (mixed $u): bool => $u === null || AksesUnit::boleh($actor, (int) $u));
    }

    public function rules(array $input): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'entri' => ['required', 'array', 'min:1', 'max:500'],
            'entri.*.pegawai_id' => ['required', 'integer', 'distinct', 'exists:pegawai,id'],
            'entri.*.status' => ['required', Rule::enum(StatusAbsenPegawai::class)],
            'entri.*.jam_masuk' => ['nullable', 'date_format:H:i'],
            'entri.*.jam_pulang' => ['nullable', 'date_format:H:i'],
            'entri.*.keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tanggal = CarbonImmutable::parse((string) $input['tanggal'])->toDateString();
        $pegawai = Pegawai::query()->withoutGlobalScopes()->whereIn('id', array_column($input['entri'], 'pegawai_id'))->get()->keyBy('id');
        $lama = AbsensiPegawai::query()->withoutGlobalScopes()->whereDate('tanggal', $tanggal)->whereIn('pegawai_id', $pegawai->keys())->get()->keyBy('pegawai_id');

        $baru = 0;
        $perubahan = [];
        $ringkasan = [];

        foreach ($input['entri'] as $i => $e) {
            /** @var Pegawai $p */
            $p = $pegawai->get((int) $e['pegawai_id']);

            if (! $p->is_aktif) {
                throw ValidationException::withMessages(["entri.{$i}.pegawai_id" => 'Pegawai '.$p->id.' tidak aktif.']);
            }

            if (! empty($e['jam_masuk']) && ! empty($e['jam_pulang']) && $e['jam_pulang'] <= $e['jam_masuk']) {
                throw ValidationException::withMessages(["entri.{$i}.jam_pulang" => 'Jam pulang harus setelah jam masuk.']);
            }

            $status = StatusAbsenPegawai::from((string) $e['status']);
            $ringkasan[$status->value] = ($ringkasan[$status->value] ?? 0) + 1;
            $hadir = in_array($status, [StatusAbsenPegawai::Hadir, StatusAbsenPegawai::DinasLuar], true);
            $nilai = [
                'status' => $status,
                'jam_masuk' => $hadir ? (($e['jam_masuk'] ?? null) ?: null) : null,
                'jam_pulang' => $hadir ? (($e['jam_pulang'] ?? null) ?: null) : null,
                'keterangan' => ($e['keterangan'] ?? null) ?: null,
            ];

            $baris = $lama->get($p->id);

            if ($baris === null) {
                AbsensiPegawai::query()->create([
                    ...$nilai,
                    'pegawai_id' => $p->id,
                    'unit_id' => $p->unit_id,
                    'tanggal' => $tanggal,
                    'kanal' => $actor->channel->value,
                    'dicatat_oleh' => $actor->userId,
                ]);
                $baru++;

                continue;
            }

            $statusLama = $baris->status->value;
            $baris->fill($nilai);

            // Jam disimpan "H:i:s"; samakan sebelum membandingkan.
            foreach (['jam_masuk', 'jam_pulang'] as $kolom) {
                if ($baris->isDirty($kolom) && substr((string) $baris->getOriginal($kolom), 0, 5) === substr((string) $baris->getAttribute($kolom), 0, 5)) {
                    $baris->setAttribute($kolom, $baris->getOriginal($kolom));
                }
            }

            if ($baris->isDirty()) {
                $perubahan[$p->id] = $statusLama === $status->value ? 'jam/keterangan diubah' : "{$statusLama} → {$status->value}";
                $baris->setAttribute('dicatat_oleh', $actor->userId);
                $baris->save();
            }
        }

        $data = ['tanggal' => $tanggal, 'baru' => $baru, 'diubah' => count($perubahan), 'ringkasan' => $ringkasan];

        if ($baru === 0 && $perubahan === []) {
            return ActionResult::ok(data: $data, before: [], after: [], warnings: ['Tidak ada perubahan.'], message: 'Tidak ada perubahan.');
        }

        return ActionResult::ok(
            data: $data,
            before: $perubahan === [] ? [] : ['perubahan' => array_map(fn (string $p): string => explode(' → ', $p)[0], $perubahan)],
            after: ['tanggal' => $tanggal, 'baru' => $baru, 'ringkasan' => $ringkasan, 'perubahan' => $perubahan],
            message: "Absensi pegawai {$tanggal} tersimpan.",
        );
    }
}
