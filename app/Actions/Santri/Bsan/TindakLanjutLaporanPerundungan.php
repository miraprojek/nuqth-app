<?php

namespace App\Actions\Santri\Bsan;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KategoriKasus;
use App\Enums\StatusKasus;
use App\Enums\StatusLaporanPerundungan;
use App\Models\KasusBk;
use App\Models\LaporanPerundungan;
use App\Models\Santri;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menindaklanjuti laporan perundungan: ubah status, beri tanggapan (dapat dibaca pelapor lewat kode lacak),
 * dan/atau buka kasus BK kategori perundungan untuk santri korban. R1.
 *
 * Input: id, status, tanggapan_laporan?, buka_kasus_santri_id?.
 */
final class TindakLanjutLaporanPerundungan extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tindak lanjut laporan perundungan';
    }

    public function permission(): string
    {
        return 'bsan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $l = LaporanPerundungan::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'id'));

        return ($l === null || $l->unit_id === null || AksesUnit::boleh($actor, $l->unit_id))
            && AksesPembinaan::santri($actor, self::id($input, 'buka_kasus_santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:laporan_perundungan,id,deleted_at,NULL'],
            'status' => ['required', Rule::enum(StatusLaporanPerundungan::class)],
            'tanggapan_laporan' => ['nullable', 'string', 'max:2000'],
            'buka_kasus_santri_id' => ['nullable', 'integer', 'exists:santri,id,deleted_at,NULL'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $laporan = LaporanPerundungan::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);

        if ($laporan->status === StatusLaporanPerundungan::Selesai) {
            throw ValidationException::withMessages(['status' => 'Laporan sudah selesai.']);
        }

        $data = ['status' => $input['status'], 'ditangani_oleh' => $actor->userId];

        if (($input['tanggapan_laporan'] ?? null) !== null && $input['tanggapan_laporan'] !== '') {
            $data['tanggapan'] = (string) $input['tanggapan_laporan'];
        }

        if (isset($input['buka_kasus_santri_id']) && $laporan->kasus_bk_id === null) {
            $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['buka_kasus_santri_id']);
            $kasus = KasusBk::query()->create([
                'unit_id' => $santri->unit_id,
                'santri_id' => $santri->id,
                'judul' => 'Laporan perundungan '.$laporan->kode_lacak,
                'kategori' => KategoriKasus::Perundungan,
                'status' => StatusKasus::Terbuka,
                'tanggal_buka' => today(),
                'sumber' => 'laporan_perundungan',
                'sumber_id' => $laporan->id,
                'penanggung_jawab_id' => $actor->userId,
            ]);
            $data['kasus_bk_id'] = $kasus->id;
        }

        $statusLama = $laporan->status->value;
        $laporan->fill($data)->save();

        return ActionResult::ok(
            data: ['id' => $laporan->id, 'kasus_bk_id' => $laporan->kasus_bk_id],
            subject: $laporan,
            before: ['status' => $statusLama],
            after: ['status' => $laporan->status->value, 'kasus_bk_id' => $laporan->kasus_bk_id, 'ditanggapi' => isset($data['tanggapan'])],
            message: "Laporan {$laporan->kode_lacak}: {$laporan->status->getLabel()}.",
        );
    }
}
