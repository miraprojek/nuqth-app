<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Queries\BentrokJadwal;
use App\Support\Akademik\KonteksRombel;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menambahkan mapel ke kelas atau mengganti ustadz pengampu & jam/minggu (SPEC §7.3 mapel_kelas).
 * Mengganti pengampu memeriksa ulang bentrok semua jadwal mapel itu. R2.
 */
final class AturPengampu extends Action
{
    use CakupanUnit;

    public function __construct(private readonly BentrokJadwal $bentrok) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Atur mapel & pengampu kelas';
    }

    public function permission(): string
    {
        return 'kelas.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'mapel_id' => ['required', 'integer', Rule::exists('mapel', 'id')->whereNull('deleted_at')],
            'pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')->where('is_aktif', true)],
            'jam_per_minggu' => ['required', 'integer', 'min:1', 'max:40'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->findOrFail($input['kelas_id']);
        $mapel = Mapel::query()->withoutGlobalScopes()->findOrFail($input['mapel_id']);

        if ($mapel->unit_id !== $kelas->unit_id) {
            throw ValidationException::withMessages(['mapel_id' => 'Mata pelajaran milik unit lain.']);
        }

        KonteksRombel::pastikanMurni($kelas, $mapel);
        KonteksRombel::pastikanTerjadwal($mapel, 'mapel_id');

        $mk = MapelKelas::query()->withoutGlobalScopes()->firstOrNew(['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id]);
        $before = $mk->exists ? ['pegawai_id' => $mk->pegawai_id, 'jam_per_minggu' => $mk->jam_per_minggu] : [];
        $pegawaiBaru = isset($input['pegawai_id']) ? (int) $input['pegawai_id'] : null;

        if ($mk->exists && $pegawaiBaru !== null && $pegawaiBaru !== $mk->pegawai_id) {
            foreach ($mk->jadwal()->withoutGlobalScopes()->with('jamPelajaran')->get() as $jadwal) {
                $temuan = array_values(array_filter(
                    $this->bentrok->cari($kelas, $jadwal->hari->value, $jadwal->jamPelajaran, $pegawaiBaru, null, $jadwal->id),
                    fn (array $b): bool => $b['jenis'] === 'ustadz',
                ));

                if ($temuan !== []) {
                    throw ValidationException::withMessages(['pegawai_id' => $temuan[0]['pesan']]);
                }
            }
        }

        $mk->fill(['pegawai_id' => $pegawaiBaru, 'jam_per_minggu' => (int) $input['jam_per_minggu']]);

        if ($mk->exists && ! $mk->isDirty()) {
            return ActionResult::ok(data: ['id' => $mk->id], before: [], after: [], warnings: ['Tidak ada perubahan.']);
        }

        $mk->save();

        return ActionResult::ok(
            data: ['id' => $mk->id],
            subject: $mk,
            before: $before,
            after: ['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id, 'pegawai_id' => $mk->pegawai_id, 'jam_per_minggu' => $mk->jam_per_minggu],
            message: "{$mapel->nama} di kelas {$kelas->nama} disimpan.",
        );
    }
}
