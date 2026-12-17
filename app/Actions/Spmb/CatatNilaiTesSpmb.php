<?php

namespace App\Actions\Spmb;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPendaftar;
use App\Models\SpmbNilai;
use App\Models\SpmbPendaftar;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat nilai tes pendaftar terverifikasi per komponen (0–100). Nilai akhir = Σ(nilai × bobot)/100, dihitung
 * bila semua komponen gelombang sudah bernilai. R1.
 *
 * Input: spmb_pendaftar_id, nilai{spmb_komponen_tes_id: nilai}, catatan?.
 */
final class CatatNilaiTesSpmb extends AksiSpmb
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat nilai tes SPMB';
    }

    public function permission(): string
    {
        return 'spmb.seleksi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehPendaftar($actor, self::id($input, 'spmb_pendaftar_id'));
    }

    public function rules(array $input): array
    {
        return [
            'spmb_pendaftar_id' => ['required', 'integer', Rule::exists('spmb_pendaftar', 'id')->whereNull('deleted_at')],
            'nilai' => ['required', 'array', 'min:1'],
            'nilai.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = SpmbPendaftar::query()->with('gelombang.komponen')->findOrFail((int) $input['spmb_pendaftar_id']);

        if ($p->status !== StatusPendaftar::Terverifikasi) {
            throw ValidationException::withMessages(['nilai' => 'Nilai hanya dicatat untuk pendaftar terverifikasi yang belum ditetapkan hasilnya.']);
        }

        $komponen = $p->gelombang->komponen->keyBy('id');
        $before = $p->nilai()->pluck('nilai', 'spmb_komponen_tes_id')->mapWithKeys(fn ($n, $id): array => ['komponen_'.$id => (float) $n])->all();
        $after = [];

        foreach ((array) $input['nilai'] as $id => $nilai) {
            if ($nilai === null || $nilai === '') {
                continue;
            }
            if (! $komponen->has((int) $id)) {
                throw ValidationException::withMessages(['nilai' => 'Komponen tes bukan milik gelombang pendaftar.']);
            }
            SpmbNilai::query()->updateOrCreate(['spmb_pendaftar_id' => $p->id, 'spmb_komponen_tes_id' => (int) $id],
                ['nilai' => round((float) $nilai, 2), 'catatan' => $input['catatan'] ?? null, 'dicatat_oleh' => $actor->userId]);
            $after['komponen_'.(int) $id] = round((float) $nilai, 2);
        }

        $tercatat = $p->nilai()->pluck('nilai', 'spmb_komponen_tes_id');
        $akhir = $komponen->isNotEmpty() && $komponen->keys()->every(fn ($id): bool => $tercatat->has($id))
            ? round($komponen->sum(fn ($k): float => (float) $tercatat[$k->id] * $k->bobot) / 100, 2)
            : null;
        $p->update(['nilai_akhir' => $akhir]);

        return ActionResult::ok(data: ['id' => $p->id, 'nilai_akhir' => $akhir], subject: $p, before: $before,
            after: [...$after, 'nilai_akhir' => $akhir],
            message: $akhir === null ? "Nilai {$p->nama} dicatat (belum lengkap)." : "Nilai akhir {$p->nama}: ".number_format($akhir, 2, ',', '.').'.');
    }
}
