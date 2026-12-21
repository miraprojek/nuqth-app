<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Models\UjianPeserta;
use App\Models\UjianSesiArsip;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menghapus percobaan seorang peserta agar bisa mengulang. Khusus admin (`cbt.hapus_sesi`), alasan wajib. Percobaan lama
 * disalin utuh ke `ujian_sesi_arsip` lebih dulu; nilai tidak pernah hilang permanen. R2.
 */
final class HapusSesi extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus sesi CBT agar mengulang';
    }

    public function permission(): string
    {
        return 'cbt.hapus_sesi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $peserta = UjianPeserta::query()->with('ujian')->find(self::id($input, 'peserta_id'));

        return parent::authorize($actor, $input) && ($peserta === null || AksesUnit::boleh($actor, $peserta->ujian->unit_id));
    }

    public function rules(array $input): array
    {
        return [
            'peserta_id' => ['required', 'integer', Rule::exists('ujian_peserta', 'id')],
            'alasan' => ['required', 'string', 'min:5', 'max:300'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = UjianPeserta::query()->with('ujian')->lockForUpdate()->findOrFail((int) $input['peserta_id']);

        if ($p->ujian->bank_soal_id === null || $p->status === StatusPeserta::Belum) {
            throw ValidationException::withMessages(['peserta_id' => 'Peserta ini belum punya sesi yang bisa dihapus.']);
        }

        $sebelum = ['status' => $p->status->value, 'nilai' => $p->nilai];
        $arsip = UjianSesiArsip::query()->create([
            'ujian_id' => $p->ujian_id,
            'santri_id' => $p->santri_id,
            'data' => [
                'peserta' => collect($p->getAttributes())->except(['kode_akses', 'resume_hash'])->all(),
                'jawaban' => $p->jawaban()->get()->toArray(),
                'kejadian' => $p->kejadian()->get()->toArray(),
            ],
            'alasan' => $input['alasan'],
            'created_by' => $actor->userId,
        ]);

        $p->jawaban()->delete();
        $p->kejadian()->delete();
        $p->fill([
            'status' => StatusPeserta::Belum, 'mulai_pada' => null, 'batas_pada' => null, 'selesai_pada' => null, 'resume_hash' => null,
            'urutan_soal_json' => null, 'jumlah_terjawab' => 0, 'sinkron_pada' => null, 'pelanggaran' => 0, 'pel_reset' => $p->pel_reset + 1,
            'nilai_objektif' => null, 'nilai_esai' => null, 'skor' => null, 'skor_maks' => null, 'nilai' => null, 'perlu_koreksi' => false,
        ])->save();

        return ActionResult::ok(
            data: ['arsip_id' => $arsip->id],
            subject: $p,
            before: $sebelum,
            after: ['status' => StatusPeserta::Belum->value, 'arsip_id' => $arsip->id],
            message: 'Sesi dihapus dan disalin ke arsip. Peserta bisa mulai lagi selama sesinya masih dibuka.',
        );
    }
}
