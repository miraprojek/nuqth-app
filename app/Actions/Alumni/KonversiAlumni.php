<?php

namespace App\Actions\Alumni;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Enums\TipeRombel;
use App\Models\Alumni;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Models\User;
use App\Support\AksesUnit;

/** Menjadikan santri lulus sebagai alumni (Tahap 12D-2, D-185). R1, idempoten. Santri yang masih punya rombel aktif dilewati; baris alumni yang sudah ada diperbarui, tidak digandakan. */
final class KonversiAlumni extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Jadikan alumni';
    }

    public function permission(): string
    {
        return 'alumni.kelola';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && Santri::query()->withoutGlobalScopes()->whereIn('id', self::daftar($input))->pluck('unit_id')->every(fn (?int $u): bool => AksesUnit::boleh($actor, $u));
    }

    public function rules(array $input): array
    {
        return ['santri_ids' => ['required', 'array', 'min:1', 'max:500'], 'santri_ids.*' => ['integer', 'distinct', 'exists:santri,id,deleted_at,NULL']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ids = [];
        $dilewati = 0;

        foreach (Santri::query()->withoutGlobalScopes()->whereIn('id', self::daftar($input))->get() as $s) {
            $a = $this->konversi($s);
            $a === null ? $dilewati++ : $ids[] = $a->id;
        }

        return ActionResult::ok(data: ['alumni_ids' => $ids, 'dilewati' => $dilewati], before: [], after: ['alumni_ids' => $ids],
            message: count($ids).' alumni tercatat'.($dilewati > 0 ? ", {$dilewati} dilewati karena masih aktif atau belum lulus" : '').'.');
    }

    /** Dipanggil juga dari kenaikan kelas massal dan penerbitan ijazah, di dalam transaksinya. */
    public function konversi(Santri $s): ?Alumni
    {
        $lulus = KelasSantri::query()->where('santri_id', $s->id)->where('status', StatusKelasSantri::Lulus->value)
            ->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()->with('unit')])->orderBy('selesai')->get();
        $terakhir = $lulus->last();

        if ($terakhir === null || $s->status !== StatusSantri::Lulus || KelasSantri::query()->where('santri_id', $s->id)->where('status', StatusKelasSantri::Aktif->value)->exists()) {
            return null;
        }

        $utama = $lulus->last(fn (KelasSantri $k): bool => $k->kelas->tipe_rombel === TipeRombel::PondokTmi) ?? $terakhir;
        $tahun = (int) ($terakhir->selesai ?? $s->tanggal_keluar ?? now())->format('Y');
        $a = Alumni::query()->withTrashed()->where('santri_id', $s->id)->lockForUpdate()->first() ?? new Alumni(['santri_id' => $s->id, 'nama' => $s->nama]);
        // Nomor & nama angkatan mengikuti teman seangkatan yang sudah diisi TU.
        $seangkatan = Alumni::query()->where('angkatan', $tahun)->whereNotNull('angkatan_ke')->first();
        $a->fill([
            'angkatan' => $tahun, 'unit_id' => $utama->kelas->unit_id, 'dikonversi_pada' => $a->dikonversi_pada ?? now(),
            'jalur' => $lulus->map(fn (KelasSantri $k): array => ['jalur' => $k->kelas->tipe_rombel->value, 'unit' => $k->kelas->unit->kode, 'tahun' => (int) ($k->selesai ?? now())->format('Y')])->unique()->values()->all(),
            'no_induk' => $a->no_induk ?? $s->nis, 'jenis_kelamin' => $a->jenis_kelamin ?? $s->jk, 'tahun_masuk' => $a->tahun_masuk ?? ($s->tanggal_masuk === null ? null : (int) $s->tanggal_masuk->format('Y')),
            'angkatan_ke' => $a->angkatan_ke ?? $seangkatan?->angkatan_ke, 'nama_angkatan' => $a->nama_angkatan ?? $seangkatan?->nama_angkatan,
        ]);

        // Akun santri yang sama dipakai seterusnya; perannya bertambah, tidak ada yang dicabut.
        $user = $s->user_id === null || Alumni::query()->withTrashed()->where('user_id', $s->user_id)->where('id', '!=', (int) $a->id)->exists() ? null : User::query()->find($s->user_id);

        if ($user !== null) {
            $a->user_id = $user->id;
            $user->assignRole('alumni');
        }

        $a->save();

        return $a;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<int>
     */
    private static function daftar(array $input): array
    {
        return array_values(array_map(intval(...), array_filter((array) ($input['santri_ids'] ?? []), is_numeric(...))));
    }
}
