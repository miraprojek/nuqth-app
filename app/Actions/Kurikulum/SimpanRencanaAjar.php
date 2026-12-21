<?php

namespace App\Actions\Kurikulum;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisRencanaAjar;
use App\Enums\Semester;
use App\Enums\StatusRencanaAjar;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\RencanaAjar;
use App\Queries\Kurikulum\PetaSilabus;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Simpan draf RPP (mapel umum/kejuruan) atau I'dad Tadris (mapel TMI) milik guru pengampu (Tahap 12B, D-141). R1.
 * Jenisnya ditentukan rumpun mapel, bukan pilihan pengguna.
 *
 * Input: rencana_ajar_id?, mapel_kelas_id (wajib saat baru), semester, judul, jumlah_pertemuan?, butir_ids[], isi{}.
 */
final class SimpanRencanaAjar extends Action
{
    use MengelolaRencanaAjar, MengubahModel;

    public function __construct(private readonly PetaSilabus $peta) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return "Simpan RPP / I'dad Tadris";
    }

    public function permission(): string
    {
        return 'rencana_ajar.buat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $rencana = self::rencana(self::id($input, 'rencana_ajar_id'));

        return parent::authorize($actor, $input)
            && $this->bolehSusun($actor, self::mapelKelas($rencana === null ? self::id($input, 'mapel_kelas_id') : $rencana->mapel_kelas_id));
    }

    public function rules(array $input): array
    {
        return [
            'rencana_ajar_id' => ['nullable', 'integer', Rule::exists('rencana_ajar', 'id')->whereNull('deleted_at')],
            'mapel_kelas_id' => ['required_without:rencana_ajar_id', 'nullable', 'integer', 'exists:mapel_kelas,id'],
            'semester' => ['required', 'integer', 'in:1,2'],
            'judul' => ['required', 'string', 'max:200'],
            'jumlah_pertemuan' => ['nullable', 'integer', 'between:1,60'],
            'butir_ids' => ['present', 'array', 'max:60'],
            'butir_ids.*' => ['integer', 'distinct'],
            'isi' => ['present', 'array'],
            'isi.*' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $rencana = self::rencana(self::id($input, 'rencana_ajar_id')) ?? new RencanaAjar(['status' => StatusRencanaAjar::Draf]);
        $baru = ! $rencana->exists;

        if (! $rencana->status->bisaDiubah()) {
            throw ValidationException::withMessages(['judul' => "Rencana ajar berstatus {$rencana->status->getLabel()} tidak dapat diubah."]);
        }

        $mk = MapelKelas::query()->withoutGlobalScopes()->findOrFail($baru ? $input['mapel_kelas_id'] : $rencana->mapel_kelas_id);
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($mk->kelas_id);
        $mapel = Mapel::query()->withoutGlobalScopes()->findOrFail($mk->mapel_id);
        $semester = Semester::from((int) $input['semester']);
        $jenis = JenisRencanaAjar::untukRumpun($mapel->rumpun);
        $butirIds = array_values(array_map(intval(...), $input['butir_ids']));
        sort($butirIds);

        if (array_diff($butirIds, $this->peta->untukKelas($kelas, $mapel->id, $semester)['butir']->modelKeys()) !== []) {
            throw ValidationException::withMessages(['butir_ids' => "Pilih butir dari silabus {$mapel->nama} {$kelas->nama} semester {$semester->getLabel()}."]);
        }

        $isi = [];

        foreach (array_keys($jenis->bagian()) as $kunci) {
            $isi[$kunci] = trim((string) ($input['isi'][$kunci] ?? '')) ?: null;
        }

        [$before, $after] = $this->ubahModel($rencana, [
            'mapel_kelas_id' => $mk->id,
            'kelas_id' => $kelas->id,
            'pegawai_id' => $baru ? $mk->pegawai_id : $rencana->pegawai_id,
            'jenis' => $jenis,
            'semester' => $semester,
            'judul' => $input['judul'],
            'jumlah_pertemuan' => (int) ($input['jumlah_pertemuan'] ?? 1),
            'isi' => $isi,
        ]);
        $lama = $rencana->butir()->pluck('silabus_butir.id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();

        if ($lama !== $butirIds) {
            $rencana->butir()->sync($butirIds);
            $before['butir_ids'] = $lama;
            $after['butir_ids'] = $butirIds;
        }

        return ActionResult::ok(
            data: ['id' => $rencana->id],
            subject: $rencana,
            before: $baru ? [] : $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
            message: $jenis->getLabel().' tersimpan.',
        );
    }
}
