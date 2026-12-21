<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Models\MapelKelas;
use App\Models\Ujian;
use App\Models\UjianKelas;
use App\Models\UjianPeserta;
use App\Support\Akademik\PenulisNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mengirim nilai ujian ke lembar nilai (komponen yang dipilih saat membuat ujian), per kelas peserta.
 * Ditolak bila masih ada esai belum dikoreksi atau nilai mapel sudah final. R1.
 */
final class KirimNilaiUjian extends Action
{
    use AksesUjian;

    public function __construct(private readonly PenulisNilai $penulis) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim nilai ujian ke lembar nilai';
    }

    public function permission(): string
    {
        return 'ujian.koreksi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input) || (! $actor->isSystem() && ! $actor->can('nilai.input'))) {
            return false;
        }

        return $this->bolehKelolaUjian($actor, $this->ujian($input['ujian_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', Rule::exists('ujian', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = Ujian::query()->withoutGlobalScopes()->findOrFail($input['ujian_id']);

        if ($ujian->komponen_nilai_id === null) {
            throw ValidationException::withMessages(['ujian_id' => 'Ujian ini tidak terhubung ke komponen nilai.']);
        }

        $peserta = UjianPeserta::query()->where('ujian_id', $ujian->id)->whereIn('status', [StatusPeserta::Selesai->value, StatusPeserta::Dikick->value])->get();

        if ($peserta->isEmpty()) {
            throw ValidationException::withMessages(['ujian_id' => 'Belum ada peserta yang selesai.']);
        }

        if ($peserta->contains(fn (UjianPeserta $p): bool => $p->perlu_koreksi)) {
            throw ValidationException::withMessages(['ujian_id' => 'Masih ada jawaban esai yang belum dikoreksi.']);
        }

        $terkirim = 0;

        foreach (UjianKelas::query()->where('ujian_id', $ujian->id)->get() as $uk) {
            $mk = MapelKelas::query()->withoutGlobalScopes()->find($uk->mapel_kelas_id);

            if ($mk === null) {
                continue;
            }

            $entri = $peserta->where('kelas_id', $uk->kelas_id)->map(fn (UjianPeserta $p): array => [
                'santri_id' => $p->santri_id,
                'komponen_nilai_id' => $ujian->komponen_nilai_id,
                'angka' => $p->nilai === null ? null : (float) $p->nilai,
            ])->values()->all();

            if ($entri === []) {
                continue;
            }

            $this->penulis->pastikanTerbuka($mk, $ujian->semester, 'ujian_id');
            $this->penulis->tulis($mk, $ujian->semester, $entri);
            $terkirim += count($entri);
        }

        UjianPeserta::query()->whereIn('id', $peserta->pluck('id'))->update(['dikirim_ke_nilai_pada' => now()]);

        return ActionResult::ok(
            data: ['terkirim' => $terkirim],
            subject: $ujian,
            before: [],
            after: ['komponen_nilai_id' => $ujian->komponen_nilai_id, 'terkirim' => $terkirim],
            message: "{$terkirim} nilai ujian dikirim ke lembar nilai.",
        );
    }
}
