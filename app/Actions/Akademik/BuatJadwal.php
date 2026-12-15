<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Queries\BentrokJadwal;

/** Menambah slot jadwal pelajaran dengan deteksi bentrok kelas/ustadz/ruang (SPEC §6.1). R2. */
final class BuatJadwal extends Action
{
    use AturanJadwal, CakupanUnit, MengubahModel;

    public function __construct(private readonly BentrokJadwal $bentrok) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah jadwal pelajaran';
    }

    public function permission(): string
    {
        return 'jadwal.create';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return $this->aturanJadwal();
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = Jadwal::query()->create($this->siapkanJadwal($this->bentrok, $input, null));

        return ActionResult::ok(
            data: ['id' => $jadwal->id],
            subject: $jadwal,
            before: [],
            after: $this->nilaiModel($jadwal, Jadwal::KOLOM),
            message: 'Jadwal ditambahkan.',
        );
    }
}
