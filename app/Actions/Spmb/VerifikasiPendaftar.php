<?php

namespace App\Actions\Spmb;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumenSpmb;
use App\Enums\StatusPendaftar;
use App\Models\SpmbPendaftar;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Keputusan verifikasi pendaftar: terverifikasi (semua berkas wajib sah) → boleh ikut tes; perbaikan (catatan untuk
 * pendaftar); batal. R1.
 *
 * Input: spmb_pendaftar_id, keputusan (terverifikasi|perbaikan|batal), catatan?.
 */
final class VerifikasiPendaftar extends AksiSpmb
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Verifikasi pendaftar SPMB';
    }

    public function permission(): string
    {
        return 'spmb.verifikasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehPendaftar($actor, self::id($input, 'spmb_pendaftar_id'));
    }

    public function rules(array $input): array
    {
        return [
            'spmb_pendaftar_id' => ['required', 'integer', Rule::exists('spmb_pendaftar', 'id')->whereNull('deleted_at')],
            'keputusan' => ['required', Rule::in([StatusPendaftar::Terverifikasi->value, StatusPendaftar::Perbaikan->value, StatusPendaftar::Batal->value])],
            'catatan' => ['nullable', 'required_if:keputusan,perbaikan', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = SpmbPendaftar::query()->with(['jalur', 'dokumen'])->findOrFail((int) $input['spmb_pendaftar_id']);
        $keputusan = StatusPendaftar::from((string) $input['keputusan']);
        $lama = $p->status;

        $bolehDari = $keputusan === StatusPendaftar::Batal
            ? [StatusPendaftar::Baru, StatusPendaftar::Perbaikan, StatusPendaftar::Terverifikasi, StatusPendaftar::Diterima, StatusPendaftar::Cadangan]
            : [StatusPendaftar::Baru, StatusPendaftar::Perbaikan, StatusPendaftar::Terverifikasi];
        if (! in_array($lama, $bolehDari, true)) {
            throw ValidationException::withMessages(['keputusan' => "Pendaftar berstatus {$lama->getLabel()} tidak dapat diubah menjadi {$keputusan->getLabel()}."]);
        }

        if ($keputusan === StatusPendaftar::Terverifikasi) {
            $terkini = $p->dokumenTerkini();
            $belum = array_filter($p->jalur->dokumen(), fn (string $label, string $jenis): bool => ($terkini[$jenis] ?? null)?->status !== StatusDokumenSpmb::Sah, ARRAY_FILTER_USE_BOTH);
            if ($belum !== []) {
                throw ValidationException::withMessages(['keputusan' => 'Berkas wajib belum sah: '.implode(', ', $belum).'.']);
            }
        }

        $p->update([
            'status' => $keputusan,
            'catatan_panitia' => $input['catatan'] ?? $p->catatan_panitia,
            'diverifikasi_pada' => $keputusan === StatusPendaftar::Terverifikasi ? now() : $p->diverifikasi_pada,
            'diverifikasi_oleh' => $keputusan === StatusPendaftar::Terverifikasi ? $actor->userId : $p->diverifikasi_oleh,
        ]);

        return ActionResult::ok(data: ['id' => $p->id, 'status' => $p->status->value], subject: $p,
            before: ['status' => $lama->value], after: ['status' => $p->status->value],
            message: "{$p->nomor} {$p->nama}: {$p->status->getLabel()}.");
    }
}
