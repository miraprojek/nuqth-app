<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\BahasaPengantar;
use App\Enums\Kesulitan;
use App\Models\Mapel;
use App\Models\Soal;
use App\Support\AksesKelas;

/**
 * Menambah soal ke bank soal unit (PG, PG kompleks, isian, esai, menjodohkan). Teks boleh Arab (RTL)
 * dan rumus LaTeX `$…$` yang dirender MathML (D-059). R1.
 */
final class BuatSoal extends Action
{
    use AturanSoal, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tambah soal';
    }

    public function permission(): string
    {
        return 'bank_soal.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Mapel::class, self::id($input, 'mapel_id'));
    }

    public function rules(array $input): array
    {
        return $this->aturanSoal();
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $this->periksaSoal($input);
        $mapel = $this->mapelUnit((int) $input['mapel_id']);

        $soal = Soal::query()->create([
            'unit_id' => $mapel->unit_id,
            'mapel_id' => $mapel->id,
            'pegawai_id' => $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId),
            'jenis' => $input['jenis'],
            'pertanyaan' => $input['pertanyaan'],
            'bahasa' => $input['bahasa'] ?? ($mapel->bahasa_pengantar ?? BahasaPengantar::Indonesia),
            'bab' => $input['bab'] ?? null,
            'kesulitan' => $input['kesulitan'] ?? Kesulitan::Sedang,
            'kunci' => $this->kunciBersih($input),
            'pembahasan' => $input['pembahasan'] ?? null,
            'is_aktif' => $input['is_aktif'] ?? true,
        ]);
        $this->simpanOpsi($soal, (array) ($input['opsi'] ?? []));

        return ActionResult::ok(
            data: ['id' => $soal->id],
            subject: $soal,
            before: [],
            after: [...$this->nilaiModel($soal, ['mapel_id', 'jenis', 'bab', 'kesulitan']), 'opsi' => $soal->opsi()->count()],
            message: 'Soal ditambahkan ke bank soal.',
        );
    }
}
