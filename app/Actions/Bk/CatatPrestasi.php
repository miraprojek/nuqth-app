<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\BidangPrestasi;
use App\Enums\JenisPoin;
use App\Enums\TingkatPrestasi;
use App\Models\KategoriPoin;
use App\Models\PrestasiSantri;
use App\Models\Santri;
use App\Support\Pembinaan\AksesPembinaan;
use App\Support\Pembinaan\PoinDisiplin;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat prestasi santri (rekap prestasi & talenta) sekaligus poin plus BK yang mengurangi poin
 * pelanggaran bersih (D-067). Poin dari kategori prestasi bila dipilih, atau 0. R1.
 *
 * Input: santri_id, judul, bidang, tingkat, peringkat?, penyelenggara?, tanggal, pelanggaran_kategori_id?.
 */
final class CatatPrestasi extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat prestasi '.mb_strtolower(istilah('santri'));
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
            'judul' => ['required', 'string', 'max:200'],
            'bidang' => ['required', Rule::enum(BidangPrestasi::class)],
            'tingkat' => ['required', Rule::enum(TingkatPrestasi::class)],
            'peringkat' => ['nullable', 'string', 'max:50'],
            'penyelenggara' => ['nullable', 'string', 'max:150'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'pelanggaran_kategori_id' => ['nullable', 'integer', Rule::exists('pelanggaran_kategori', 'id')->where('jenis', JenisPoin::Prestasi->value)->where('is_aktif', true)->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $ta = PoinDisiplin::tahunAjaranAktif($santri->unit_id)
            ?? throw ValidationException::withMessages(['santri_id' => 'Unit belum punya tahun ajaran aktif.']);
        $kategori = isset($input['pelanggaran_kategori_id'])
            ? KategoriPoin::query()->withoutGlobalScopes(['unit', 'kelas'])->find((int) $input['pelanggaran_kategori_id'])
            : null;

        $prestasi = PrestasiSantri::query()->create([
            'unit_id' => $santri->unit_id,
            'tahun_ajaran_id' => $ta,
            'santri_id' => $santri->id,
            'pelanggaran_kategori_id' => $kategori?->id,
            'judul' => trim((string) $input['judul']),
            'bidang' => $input['bidang'],
            'tingkat' => $input['tingkat'],
            'peringkat' => ($input['peringkat'] ?? null) ?: null,
            'penyelenggara' => ($input['penyelenggara'] ?? null) ?: null,
            'tanggal' => $input['tanggal'],
            'poin' => $kategori === null ? 0 : $kategori->poin,
            'status' => 'tercatat',
        ]);

        return ActionResult::ok(
            data: ['id' => $prestasi->id, 'poin' => $prestasi->poin],
            subject: $prestasi,
            before: [],
            after: $this->nilaiModel($prestasi, ['santri_id', 'judul', 'bidang', 'tingkat', 'peringkat', 'tanggal', 'poin']),
            message: "Prestasi {$santri->nama} tercatat.",
        );
    }
}
