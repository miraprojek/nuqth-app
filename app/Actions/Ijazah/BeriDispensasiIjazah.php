<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Ijazah\Concerns\MemeriksaPengajuan;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\SyaratIjazah;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Dispensasi satu syarat dengan alasan tercatat (Tahap 12D-2). R2. Tagihan tidak berubah; berlaku hanya sampai nominal saat diberikan. */
final class BeriDispensasiIjazah extends Action
{
    use MemeriksaPengajuan;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Beri dispensasi syarat ijazah';
    }

    public function permission(): string
    {
        return 'ijazah.dispensasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehPengajuan($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'pengajuan_id' => self::aturanPengajuan(),
            'syarat' => ['required', Rule::in(array_map(fn (SyaratIjazah $s): string => $s->value, array_filter(SyaratIjazah::cases(), fn (SyaratIjazah $s): bool => $s->bisaDispensasi())))],
            'alasan' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = $this->pengajuanBerjalan((int) $input['pengajuan_id']);
        self::bukanPengaju($actor, $p, 'memberi dispensasi untuk');
        $c = $this->segarkan($p)->first(fn ($c): bool => $c->syarat->value === $input['syarat']);

        if ($c === null || $c->terpenuhi) {
            throw ValidationException::withMessages(['syarat' => 'Syarat ini sudah terpenuhi atau tidak aktif, jadi tidak perlu dispensasi.']);
        }

        $sebelum = ['syarat' => $c->syarat->value, 'dispensasi_alasan' => $c->dispensasi_alasan, 'dispensasi_nominal' => $c->dispensasi_nominal];
        $c->fill(['dispensasi_alasan' => $input['alasan'], 'dispensasi_oleh' => $actor->userId, 'dispensasi_pada' => now(), 'dispensasi_nominal' => $c->nominal])->save();

        return ActionResult::ok(
            data: ['clearance_id' => $c->id], subject: $p, before: $sebelum,
            after: ['syarat' => $c->syarat->value, 'dispensasi_alasan' => $input['alasan'], 'dispensasi_nominal' => $c->nominal, 'rincian' => $c->rincian],
            message: "Dispensasi \"{$c->syarat->getLabel()}\" dicatat.",
        );
    }
}
