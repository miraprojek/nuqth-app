<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Bk\Concerns\MemicuAmbang;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPoin;
use App\Enums\StatusSantri;
use App\Models\KategoriPoin;
use App\Models\Pelanggaran;
use App\Models\Santri;
use App\Support\Pembinaan\AksesPembinaan;
use App\Support\Pembinaan\PoinDisiplin;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat pelanggaran santri (SPEC §6.7 BK, MCP `bk_catat_pelanggaran` R1). Poin disalin dari kategori.
 * Bila poin bersih melewati ambang, tindakan disiplin dibuat dan — untuk ambang surat panggilan/skorsing —
 * Surat Panggilan Wali otomatis terbit bernomor beserta PDF (D-067).
 *
 * Input: santri_id, pelanggaran_kategori_id, waktu?, uraian?, lokasi?, sumber?.
 */
final class CatatPelanggaran extends Action
{
    use MemicuAmbang, MengubahModel;

    public const SUMBER = ['manual', 'asrama', 'keamanan_kelas', 'absensi', 'izin', 'laporan'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat pelanggaran '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'bk.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesPembinaan::santri($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'pelanggaran_kategori_id' => ['required', 'integer', Rule::exists('pelanggaran_kategori', 'id')->where('jenis', JenisPoin::Pelanggaran->value)->where('is_aktif', true)->whereNull('deleted_at')],
            'waktu' => ['nullable', 'date', 'before_or_equal:now'],
            'uraian' => ['nullable', 'string', 'max:1000'],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'sumber' => ['nullable', Rule::in(self::SUMBER)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $kategori = KategoriPoin::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['pelanggaran_kategori_id']);

        if ($santri->status !== StatusSantri::Aktif) {
            throw ValidationException::withMessages(['santri_id' => istilah('santri').' tidak aktif.']);
        }

        if ($kategori->unit_id !== null && $kategori->unit_id !== $santri->unit_id) {
            throw ValidationException::withMessages(['pelanggaran_kategori_id' => 'Kategori ini milik unit lain.']);
        }

        $ta = PoinDisiplin::tahunAjaranAktif($santri->unit_id)
            ?? throw ValidationException::withMessages(['santri_id' => 'Unit belum punya tahun ajaran aktif.']);

        $pelanggaran = Pelanggaran::query()->create([
            'unit_id' => $santri->unit_id,
            'tahun_ajaran_id' => $ta,
            'santri_id' => $santri->id,
            'pelanggaran_kategori_id' => $kategori->id,
            'waktu' => isset($input['waktu']) ? Carbon::parse((string) $input['waktu']) : now(),
            'poin' => $kategori->poin,
            'uraian' => ($input['uraian'] ?? null) ?: null,
            'lokasi' => ($input['lokasi'] ?? null) ?: null,
            'sumber' => $input['sumber'] ?? 'manual',
            'status' => 'tercatat',
            'pelapor_id' => $actor->userId,
        ]);

        $picu = $this->picuAmbang($santri, $ta, $actor->userId);
        $peringatan = [];

        foreach ($picu['tindakan'] as $t) {
            $peringatan[] = "Ambang terlampaui: {$t->tindakan->getLabel()}.";
        }

        foreach ($picu['surat'] as $s) {
            $peringatan[] = "Surat panggilan {$s->nomor} otomatis diterbitkan.";
        }

        return ActionResult::ok(
            data: [
                'id' => $pelanggaran->id,
                'poin' => $pelanggaran->poin,
                'poin_bersih' => $picu['bersih'],
                'tindakan_ids' => array_map(fn ($t): int => $t->id, $picu['tindakan']),
                'surat_panggilan_ids' => array_map(fn ($s): int => $s->id, $picu['surat']),
            ],
            subject: $pelanggaran,
            before: [],
            after: [
                ...$this->nilaiModel($pelanggaran, ['santri_id', 'pelanggaran_kategori_id', 'poin', 'lokasi', 'sumber']),
                'poin_bersih' => $picu['bersih'],
                'surat_panggilan' => array_map(fn ($s): ?string => $s->nomor, $picu['surat']),
            ],
            warnings: $peringatan,
            message: "Pelanggaran {$santri->nama} tercatat ({$kategori->poin} poin; total bersih {$picu['bersih']}).",
        );
    }
}
