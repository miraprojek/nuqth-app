<?php

namespace App\Actions\Potensi\Sesi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusSesiPotensi;
use App\Models\Kelas;
use App\Models\PotensiInstrumen;
use App\Models\PotensiSesi;
use App\Support\Akademik\Periode;
use App\Support\AksesUnit;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Buat sesi (DRAFT) atau sunting lewat `sesi_id`. Setelah aktif hanya nama, jadwal selesai, dan tampil hasil yang bisa diubah. R1. */
final class BuatSesiPotensi extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan sesi potensi';
    }

    public function permission(): string
    {
        return 'potensi.sesi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        // Rombel unit lain boleh ikut (santri dua rombel), asalkan pembuat sesi juga berhak atas unit itu.
        $kelasUnit = Kelas::query()->withoutGlobalScopes()->whereIn('id', array_filter((array) ($input['kelas_ids'] ?? []), is_numeric(...)))->pluck('unit_id')->unique();

        return parent::authorize($actor, $input)
            && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, PotensiSesi::class, self::id($input, 'sesi_id'))
            && $kelasUnit->every(fn (int $id): bool => AksesUnit::boleh($actor, $id));
    }

    public function rules(array $input): array
    {
        return [
            'sesi_id' => ['nullable', 'integer', Rule::exists('potensi_sesi', 'id')->whereNull('deleted_at')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'tahun_ajaran_id' => ['required', 'integer', Rule::exists('tahun_ajaran', 'id')->where('unit_id', $input['unit_id'] ?? 0)->whereNull('deleted_at')],
            'semester' => ['required', Rule::enum(Semester::class)],
            'instrumen_id' => ['required', 'integer', Rule::exists('potensi_instrumen', 'id')->where('aktif', true)->whereNull('deleted_at')],
            'nama' => ['required', 'string', 'max:150'],
            'kelas_ids' => ['required', 'array', 'min:1', 'max:60'],
            'kelas_ids.*' => ['integer', 'distinct', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'mulai' => ['nullable', 'date'],
            'selesai' => ['nullable', 'date', ...(filled($input['mulai'] ?? null) ? ['after:mulai'] : [])],
            'acak_soal' => ['sometimes', 'boolean'],
            'tampil_hasil' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $instrumen = PotensiInstrumen::query()->withoutGlobalScope('unit')->findOrFail($input['instrumen_id']);
        $kelasIds = array_map(intval(...), array_values($input['kelas_ids']));

        if ($instrumen->unit_id !== null && $instrumen->unit_id !== (int) $input['unit_id']) {
            throw ValidationException::withMessages(['instrumen_id' => 'Instrumen ini milik unit lain.']);
        }

        if (Kelas::query()->withoutGlobalScopes()->whereIn('id', $kelasIds)->whereNotIn('tahun_ajaran_id', Periode::setara((int) $input['tahun_ajaran_id']))->exists()) {
            throw ValidationException::withMessages(['kelas_ids' => 'Semua kelas harus dari tahun ajaran yang sama dengan sesi.']);
        }

        $sesi = isset($input['sesi_id']) ? PotensiSesi::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['sesi_id']) : new PotensiSesi(['status' => StatusSesiPotensi::Draft]);

        if ($sesi->exists && $sesi->unit_id !== (int) $input['unit_id']) {
            throw ValidationException::withMessages(['unit_id' => 'Unit sesi tidak bisa dipindah.']);
        }

        $data = [
            'nama' => $input['nama'],
            'selesai' => isset($input['selesai']) ? Carbon::parse($input['selesai']) : null,
            'tampil_hasil' => $input['tampil_hasil'] ?? true,
        ];

        if ($sesi->status === StatusSesiPotensi::Draft) {
            $data += [
                'unit_id' => (int) $input['unit_id'], 'tahun_ajaran_id' => (int) $input['tahun_ajaran_id'], 'semester' => Semester::from((int) $input['semester']),
                'instrumen_id' => $instrumen->id, 'responden' => $instrumen->responden, 'kelas_ids' => $kelasIds,
                'mulai' => isset($input['mulai']) ? Carbon::parse($input['mulai']) : null,
                'acak_soal' => $input['acak_soal'] ?? $instrumen->acak_soal,
            ];
        }

        $ringkas = fn (): array => ['nama' => $sesi->nama, 'kelas_ids' => $sesi->kelas_ids, 'mulai' => $sesi->mulai?->toDateTimeString(), 'selesai' => $sesi->selesai?->toDateTimeString(), 'tampil_hasil' => $sesi->tampil_hasil];
        $before = $sesi->exists ? $ringkas() : [];
        $sesi->fill($data)->save();
        $jumlah = $sesi->peserta()->count();

        return ActionResult::ok(data: ['sesi_id' => $sesi->id, 'jumlah_peserta' => $jumlah], subject: $sesi, before: $before, after: $ringkas(),
            message: "Sesi tersimpan untuk {$jumlah} ".istilah('santri').'.');
    }
}
