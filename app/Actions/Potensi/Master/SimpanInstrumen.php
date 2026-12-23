<?php

namespace App\Actions\Potensi\Master;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiButir;
use App\Models\PotensiDimensi;
use App\Models\PotensiInstrumen;
use App\Models\PotensiKategori;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Sunting instrumen: setelan, teks butir, dimensi, dan band. Instrumen bawaan hanya oleh pengguna semua unit; unit lain menyalinnya dulu. R1. */
final class SimpanInstrumen extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan instrumen potensi';
    }

    public function permission(): string
    {
        return 'potensi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, PotensiInstrumen::class, self::id($input, 'instrumen_id'));
    }

    public function rules(array $input): array
    {
        $id = self::id($input, 'instrumen_id') ?? 0;

        return [
            'instrumen_id' => ['required', 'integer', Rule::exists('potensi_instrumen', 'id')->whereNull('deleted_at')],
            'nama' => ['sometimes', 'required', 'string', 'max:200'],
            'deskripsi' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'petunjuk' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'disclaimer' => ['sometimes', 'required', 'string', 'max:2000'],
            'ambang_dominan' => ['sometimes', 'nullable', 'numeric', 'between:1,100'],
            'fallback_maks' => ['sometimes', 'boolean'],
            'acak_soal' => ['sometimes', 'boolean'],
            'min_detik_wajar' => ['sometimes', 'nullable', 'integer', 'between:0,7200'],
            'aktif' => ['sometimes', 'boolean'],
            'butir' => ['sometimes', 'array', 'max:500'],
            'butir.*.id' => ['required', 'integer', Rule::exists('potensi_butir', 'id')->where('instrumen_id', $id)],
            'butir.*.teks' => ['required', 'string', 'max:1000'],
            'butir.*.aktif' => ['sometimes', 'boolean'],
            'dimensi' => ['sometimes', 'array', 'max:50'],
            'dimensi.*.id' => ['required', 'integer', Rule::exists('potensi_dimensi', 'id')->where('instrumen_id', $id)],
            'dimensi.*.nama' => ['required', 'string', 'max:100'],
            'dimensi.*.deskripsi' => ['sometimes', 'array'],
            'dimensi.*.deskripsi.*' => ['nullable', 'string', 'max:3000'],
            'kategori' => ['sometimes', 'array', 'max:20'],
            'kategori.*.id' => ['required', 'integer', Rule::exists('potensi_kategori', 'id')->where('instrumen_id', $id)],
            'kategori.*.batas_atas' => ['required', 'numeric', 'between:1,100'],
            'kategori.*.label' => ['required', 'string', 'max:40'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $instrumen = PotensiInstrumen::query()->withoutGlobalScope('unit')->findOrFail($input['instrumen_id']);
        $kolom = array_intersect_key($input, array_flip(['nama', 'deskripsi', 'petunjuk', 'disclaimer', 'ambang_dominan', 'fallback_maks', 'acak_soal', 'min_detik_wajar', 'aktif']));
        $batas = array_map(fn (array $k): float => (float) $k['batas_atas'], $input['kategori'] ?? []);

        if ($batas !== [] && (max($batas) < 100 || count(array_unique($batas)) !== count($batas))) {
            throw ValidationException::withMessages(['kategori' => 'Batas atas band tidak boleh sama, dan band tertinggi harus 100.']);
        }

        $before = $instrumen->only(array_keys($kolom));
        $instrumen->fill($kolom)->save();
        $ubah = 0;

        foreach ($input['butir'] ?? [] as $b) {
            $butir = PotensiButir::query()->findOrFail($b['id'])->fill(['teks' => trim($b['teks'])]);

            if (array_key_exists('aktif', $b) && (bool) $b['aktif'] !== $butir->aktif) {
                if ($instrumen->status_validasi !== 'UJI_COBA') {
                    throw ValidationException::withMessages(['butir' => 'Butir hanya bisa dinonaktifkan selama instrumen berstatus uji coba.']);
                }

                $butir->fill(['aktif' => (bool) $b['aktif']]);
            }

            $ubah += $butir->isDirty() ? 1 : 0;
            $butir->save();
        }

        foreach ($input['dimensi'] ?? [] as $d) {
            $dimensi = PotensiDimensi::query()->findOrFail($d['id']);
            $dimensi->fill(['nama' => $d['nama'], 'deskripsi' => [...$dimensi->deskripsi, ...array_map(strval(...), array_intersect_key($d['deskripsi'] ?? [], $dimensi->deskripsi))]]);
            $ubah += $dimensi->isDirty() ? 1 : 0;
            $dimensi->save();
        }

        foreach ($input['kategori'] ?? [] as $k) {
            $band = PotensiKategori::query()->findOrFail($k['id'])->fill(['batas_atas' => $k['batas_atas'], 'label' => $k['label']]);
            $ubah += $band->isDirty() ? 1 : 0;
            $band->save();
        }

        return ActionResult::ok(
            data: ['instrumen_id' => $instrumen->id, 'rincian_berubah' => $ubah],
            subject: $instrumen,
            before: $before + ['rincian_berubah' => 0],
            after: $instrumen->only(array_keys($kolom)) + ['rincian_berubah' => $ubah],
            message: 'Instrumen tersimpan. Hasil yang sudah ada baru berubah setelah dihitung ulang.',
        );
    }
}
