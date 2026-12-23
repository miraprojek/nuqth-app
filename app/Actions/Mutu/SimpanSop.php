<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSop;
use App\Models\Divisi;
use App\Models\Sop;
use App\Models\StrukturOrganisasi;
use App\Mutu\Bidang;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/** Tambah/ubah identitas dan sasaran SOP (D-222). Isi berversi lewat TerbitkanVersiSop, pencabutan lewat CabutSop (SPEC §6.9). R1. */
final class SimpanSop extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan SOP';
    }

    public function permission(): string
    {
        return 'mutu.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'sop_id');

        // Tanpa `unit_id` SOP baru berlaku se-pondok, jadi pengguna terbatas unit wajib menyebut unitnya.
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Sop::class, $id)
            && ($id === null ? AksesUnit::boleh($actor, self::id($input, 'unit_id')) : $this->bolehUnitInput($actor, $input));
    }

    public function rules(array $input): array
    {
        return [
            'sop_id' => ['nullable', 'integer', Rule::exists('sop', 'id')->whereNull('deleted_at')],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'kode' => ['required', 'string', 'max:30', Rule::unique('sop', 'kode')->ignore($input['sop_id'] ?? null)],
            'judul' => ['required', 'string', 'max:191'],
            'bidang' => ['required', Bidang::aturan()],
            'pemilik_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'divisi_ids' => ['sometimes', 'array', 'max:50'],
            'divisi_ids.*' => ['integer', 'distinct', Rule::exists('divisi', 'id')->whereNull('deleted_at')],
            'jabatan_ids' => ['sometimes', 'array', 'max:100'],
            'jabatan_ids.*' => ['integer', 'distinct', Rule::exists('struktur_organisasi', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = self::id($input, 'sop_id');
        $s = $id === null ? new Sop(['status' => StatusSop::Draf]) : Sop::query()->lockForUpdate()->findOrFail($id);
        $lama = $this->sasaran($s);
        $baru = ['divisi' => $this->ids($input, 'divisi_ids', $lama['divisi']), 'jabatan' => $this->ids($input, 'jabatan_ids', $lama['jabatan'])];
        $unit = array_key_exists('unit_id', $input) ? self::id($input, 'unit_id') : $s->unit_id;

        if ($unit !== null && (Divisi::query()->withoutGlobalScope('unit')->whereKey($baru['divisi'])->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', '!=', $unit))->exists()
            || StrukturOrganisasi::query()->withoutGlobalScope('unit')->whereKey($baru['jabatan'])->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', '!=', $unit))->exists())) {
            return ActionResult::rejected('Sasaran harus divisi atau jabatan dari unit SOP ini.');
        }

        [$before, $after] = $this->ubahModel($s, array_intersect_key($input, array_flip(['unit_id', 'kode', 'judul', 'bidang', 'pemilik_user_id'])));

        if ($baru !== $lama) {
            $s->sasaran()->delete();
            $s->sasaran()->createMany([...array_map(fn (int $i): array => ['divisi_id' => $i], $baru['divisi']), ...array_map(fn (int $i): array => ['struktur_organisasi_id' => $i], $baru['jabatan'])]);
            $before['sasaran'] = $lama;
            $after['sasaran'] = $baru;
        }

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: $id === null ? [] : $before, after: $after,
            message: $id === null ? "SOP {$s->kode} dibuat sebagai draf. Terbitkan versi pertama agar berlaku." : "SOP {$s->kode} diperbarui.");
    }

    /** @return array{divisi: list<int>, jabatan: list<int>} */
    private function sasaran(Sop $s): array
    {
        $baris = $s->exists ? $s->sasaran()->get() : collect();
        $urut = fn (string $kolom): array => $baris->pluck($kolom)->filter()->map(fn (mixed $i): int => (int) $i)->sort()->values()->all();

        return ['divisi' => $urut('divisi_id'), 'jabatan' => $urut('struktur_organisasi_id')];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<int>  $bawaan
     * @return list<int>
     */
    private function ids(array $input, string $kunci, array $bawaan): array
    {
        return is_array($input[$kunci] ?? null) ? collect($input[$kunci])->map(fn (mixed $i): int => (int) $i)->sort()->values()->all() : $bawaan;
    }
}
