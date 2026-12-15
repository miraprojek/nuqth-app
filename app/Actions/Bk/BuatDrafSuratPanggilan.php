<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Bk\Concerns\MenerbitkanSurat;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSuratPanggilan;
use App\Models\Santri;
use App\Models\SuratPanggilan;
use App\Support\Pembinaan\AksesPembinaan;
use App\Support\Pembinaan\PoinDisiplin;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Membuat draf surat panggilan wali secara manual (MCP `bk_draf_surat_panggilan` R1). Belum bernomor;
 * penerbitan = TerbitkanSuratPanggilan, pengiriman ke wali = KirimSuratPanggilan (R2).
 *
 * Input: santri_id, perihal, alasan, jadwal_panggil?, tempat?.
 */
final class BuatDrafSuratPanggilan extends Action
{
    use MenerbitkanSurat, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buat draf surat panggilan '.mb_strtolower(istilah('wali'));
    }

    public function permission(): string
    {
        return 'bk.surat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesPembinaan::santri($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'perihal' => ['required', 'string', 'max:200'],
            'alasan' => ['required', 'string', 'min:5', 'max:2000'],
            'jadwal_panggil' => ['nullable', 'date', 'after:now'],
            'tempat' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $ta = PoinDisiplin::tahunAjaranAktif($santri->unit_id)
            ?? throw ValidationException::withMessages(['santri_id' => 'Unit belum punya tahun ajaran aktif.']);

        $surat = SuratPanggilan::query()->create([
            'unit_id' => $santri->unit_id,
            'tahun_ajaran_id' => $ta,
            'santri_id' => $santri->id,
            'perihal' => trim((string) $input['perihal']),
            'alasan' => trim((string) $input['alasan']),
            'poin' => PoinDisiplin::santri($santri->id, $ta)['bersih'],
            'jadwal_panggil' => isset($input['jadwal_panggil']) ? Carbon::parse((string) $input['jadwal_panggil']) : $this->jadwalBawaan(),
            'tempat' => ($input['tempat'] ?? null) ?: (string) pengaturan('bk.tempat_panggilan', 'Ruang Bimbingan Konseling'),
            'status' => StatusSuratPanggilan::Draf,
            'otomatis' => false,
        ]);

        return ActionResult::ok(
            data: ['id' => $surat->id, 'status' => $surat->status->value],
            subject: $surat,
            before: [],
            after: [...$this->nilaiModel($surat, ['santri_id', 'perihal', 'tempat', 'status']), 'jadwal_panggil' => $surat->jadwal_panggil->toDateTimeString()],
            message: "Draf surat panggilan untuk {$santri->nama} dibuat.",
        );
    }
}
