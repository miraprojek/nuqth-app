<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusUjian;
use App\Models\Mapel;
use App\Models\Ujian;
use App\Support\AksesKelas;

/** Membuat ujian/kuis (draf): kelas peserta, butir soal dari bank soal, durasi & jadwal (SPEC §6.3). R1. */
final class BuatUjian extends Action
{
    use AturanUjian, CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buat ujian';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Mapel::class, self::id($input, 'mapel_id'));
    }

    public function rules(array $input): array
    {
        return $this->aturanUjian();
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        [, $daftar, $kolom] = $this->siapkanUjian($actor, $input);

        $ujian = Ujian::query()->create([
            ...$kolom,
            'pegawai_id' => $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId),
            'status' => StatusUjian::Draft,
        ]);
        $this->simpanRincian($ujian, $daftar, (array) ($input['soal'] ?? []));

        return ActionResult::ok(
            data: ['id' => $ujian->id],
            subject: $ujian,
            before: [],
            after: ['judul' => $ujian->judul, 'mapel_id' => $ujian->mapel_id, 'kelas' => count($daftar), 'soal' => count((array) ($input['soal'] ?? []))],
            message: "Ujian {$ujian->judul} dibuat sebagai draf.",
        );
    }
}
