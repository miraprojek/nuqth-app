<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KomponenUjianPraktik;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tambah/ubah komponen Ujian Praktik satu unit (D-187). Baris dicocokkan lewat `id`, bukan `kode`, jadi kode boleh diganti.
 * Komponen yang tidak dikirim dibiarkan; tidak ada penghapusan, cukup `aktif` = false. R1.
 */
final class SimpanKomponenUjianPraktik extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan komponen ujian praktik';
    }

    public function permission(): string
    {
        return 'ijazah.pengaturan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'komponen' => ['present', 'array', 'max:30'],
            'komponen.*.id' => ['nullable', 'integer', 'distinct', Rule::exists('komponen_ujian_praktik', 'id')->where('unit_id', self::id($input, 'unit_id'))->whereNull('deleted_at')],
            'komponen.*.kode' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/', 'distinct:ignore_case'],
            'komponen.*.nama_id' => ['required', 'string', 'max:100'],
            'komponen.*.nama_ar' => ['nullable', 'string', 'max:100'],
            'komponen.*.nama_en' => ['nullable', 'string', 'max:100'],
            'komponen.*.kkm' => ['required', 'integer', 'between:0,100'],
            'komponen.*.urutan' => ['required', 'integer', 'between:0,999'],
            'komponen.*.aktif' => ['required', 'boolean'],
            'komponen.*.wajib_lulus' => ['required', 'boolean'],
            'komponen.*.masuk_kumulatif' => ['required', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unitId = (int) $input['unit_id'];
        $ada = KomponenUjianPraktik::query()->withoutGlobalScopes()->where('unit_id', $unitId)->lockForUpdate()->get()->keyBy('id');
        $dikirim = array_filter(array_column($input['komponen'], 'id'));
        $lain = $ada->except($dikirim)->map(fn (KomponenUjianPraktik $k): string => mb_strtoupper($k->kode))->all();
        $before = $after = [];

        foreach ($input['komponen'] as $i => $b) {
            if (in_array(mb_strtoupper($b['kode']), $lain, true)) {
                throw ValidationException::withMessages(["komponen.{$i}.kode" => "Kode {$b['kode']} sudah dipakai komponen lain di unit ini."]);
            }
        }

        // Kode yang berganti dilepas dulu supaya dua komponen boleh bertukar kode tanpa menabrak indeks unik.
        foreach ($input['komponen'] as $b) {
            $lama = isset($b['id']) ? $ada->get((int) $b['id']) : null;

            if ($lama !== null && $lama->kode !== mb_strtoupper($b['kode'])) {
                KomponenUjianPraktik::query()->withoutGlobalScopes()->whereKey($lama->id)->update(['kode' => "~{$lama->id}"]);
            }
        }

        foreach ($input['komponen'] as $b) {
            $k = (isset($b['id']) ? $ada->get((int) $b['id']) : null) ?? new KomponenUjianPraktik(['unit_id' => $unitId]);
            [$sebelum, $sesudah] = $this->ubahModel($k, [...array_intersect_key($b, array_flip(KomponenUjianPraktik::KOLOM)), 'kode' => mb_strtoupper($b['kode'])]);

            if ($sesudah !== []) {
                $before["komponen_{$k->id}"] = $sebelum;
                $after["komponen_{$k->id}"] = $sesudah;
            }
        }

        return ActionResult::ok(
            data: ['diubah' => count($after)],
            before: $before,
            after: $after === [] ? [] : ['unit_id' => $unitId, ...$after],
            message: $after === [] ? 'Tidak ada komponen yang berubah.' : count($after).' komponen ujian praktik tersimpan.',
        );
    }
}
