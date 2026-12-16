<?php

namespace App\Actions\Spmb;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumenSpmb;
use App\Enums\StatusPendaftar;
use App\Models\SpmbJalur;
use App\Models\SpmbPendaftar;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Unggah/ganti satu berkas pendaftar: oleh pendaftar dari halaman Cek Status (kunci = tanggal lahir) atau oleh panitia.
 * Bila pendaftar berstatus "perlu perbaikan" dan tidak ada lagi berkas yang diminta diganti, status kembali "baru"
 * agar masuk antrean verifikasi. R1.
 *
 * Input: spmb_pendaftar_id, jenis, path (spmb/masuk/...), nama_asli?, tanggal_lahir? (wajib bagi publik).
 */
final class UnggahDokumenSpmb extends AksiSpmb
{
    use BerkasSpmb;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unggah berkas SPMB';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isSystem() || ($actor->can('spmb.verifikasi') && $this->bolehPendaftar($actor, self::id($input, 'spmb_pendaftar_id')))) {
            return true;
        }

        $p = SpmbPendaftar::query()->find(self::id($input, 'spmb_pendaftar_id'));

        return $p !== null && $p->cocokTanggalLahir(is_string($input['tanggal_lahir'] ?? null) ? $input['tanggal_lahir'] : null);
    }

    public function rules(array $input): array
    {
        return [
            'spmb_pendaftar_id' => ['required', 'integer', Rule::exists('spmb_pendaftar', 'id')->whereNull('deleted_at')],
            'jenis' => ['required', Rule::in(array_keys(SpmbJalur::DOKUMEN))],
            'path' => ['required', 'string', $this->aturanBerkasMasuk()],
            'nama_asli' => ['nullable', 'string', 'max:191'],
            'tanggal_lahir' => ['nullable', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = SpmbPendaftar::query()->findOrFail((int) $input['spmb_pendaftar_id']);

        if (! in_array($p->status, [StatusPendaftar::Baru, StatusPendaftar::Perbaikan], true)) {
            throw ValidationException::withMessages(['path' => 'Berkas tidak dapat diubah pada tahap ini.']);
        }

        $d = $this->simpanBerkas($p, (string) $input['jenis'], (string) $input['path'], $input['nama_asli'] ?? null);
        $statusLama = $p->status;

        if ($p->status === StatusPendaftar::Perbaikan && ! $p->dokumen()->where('status', StatusDokumenSpmb::Perbaiki->value)->exists()) {
            $p->update(['status' => StatusPendaftar::Baru]);
        }

        return ActionResult::ok(data: ['dokumen_id' => $d->id, 'status' => $p->status->value], subject: $p,
            before: ['status' => $statusLama->value], after: ['jenis' => $d->jenis, 'status' => $p->status->value],
            message: "Berkas {$d->label()} diterima.");
    }
}
