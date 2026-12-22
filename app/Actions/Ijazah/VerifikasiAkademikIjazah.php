<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Ijazah\Concerns\MemeriksaPengajuan;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\IjazahClearance;

/** Verifikasi kelulusan, data diri, dan pinjaman (Tahap 12D-2). R2. Verifikator melengkapi nama ayah & tempat lahir berhuruf Arab yang dicetak di ijazah. */
final class VerifikasiAkademikIjazah extends Action
{
    use MemeriksaPengajuan;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Verifikasi akademik ijazah';
    }

    public function permission(): string
    {
        return 'ijazah.verifikasi_akademik';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehPengajuan($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'pengajuan_id' => self::aturanPengajuan(),
            'nama_arab' => ['nullable', 'string', 'max:150', 'regex:/^[\p{Arabic}\s\p{M}.،-]+$/u'],
            'nama_ayah_arab' => ['required', 'string', 'max:150', 'regex:/^[\p{Arabic}\s\p{M}.،-]+$/u'],
            'tempat_lahir_arab' => ['required', 'string', 'max:80', 'regex:/^[\p{Arabic}\s\p{M}.،-]+$/u'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = $this->pengajuanBerjalan((int) $input['pengajuan_id']);
        $sebelum = ['status' => $p->status->value, 'data_arab' => $p->data_arab, 'nama_arab' => $p->santri->nama_arab];

        if (filled($input['nama_arab'] ?? null)) {
            $p->santri->forceFill(['nama_arab' => $input['nama_arab']])->save();
        }

        $p->data_arab = ['nama_ayah' => $input['nama_ayah_arab'], 'tempat_lahir' => $input['tempat_lahir_arab']];
        self::tolakBilaTertahan($this->segarkan($p)->reject(fn (IjazahClearance $c): bool => $c->syarat->keuangan()));
        $p->fill(['akademik_oleh' => $actor->userId, 'akademik_pada' => now()]);
        self::majukanStatus($p);
        $p->save();

        return ActionResult::ok(data: ['pengajuan_id' => $p->id, 'status' => $p->status->value], subject: $p, before: $sebelum,
            after: ['status' => $p->status->value, 'data_arab' => $p->data_arab, 'nama_arab' => $p->santri->nama_arab, 'akademik' => 'terverifikasi'], message: 'Verifikasi akademik tersimpan.');
    }
}
