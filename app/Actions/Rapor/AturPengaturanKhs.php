<?php

namespace App\Actions\Rapor;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KomponenNilai;
use App\Models\PengaturanRapor;
use App\Support\Akademik\HitungKhs;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Atur bobot & pemetaan KHS rombel pondok + aturan EWS per unit (Tahap 12D-1, D-166/D-168). R2.
 * Pemetaan menerima kode komponen apa pun yang aktif di unit (termasuk praktik, hafalan, buatan sendiri);
 * satu komponen hanya boleh di satu kolom. Kolom NK boleh kosong (otomatis dari absensi harian).
 */
final class AturPengaturanKhs extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Atur bobot KHS & aturan EWS';
    }

    public function permission(): string
    {
        return 'komponen_nilai.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        $kolom = [];

        foreach (HitungKhs::KOLOM as $k) {
            $kolom["khs_bobot.{$k}"] = ['required', 'integer', 'min:0', 'max:100'];
            $kolom["khs_pemetaan.{$k}"] = ['present', 'array'];
            $kolom["khs_pemetaan.{$k}.*"] = ['string', 'max:30'];
        }

        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'khs_bobot' => ['required', 'array'],
            'khs_pemetaan' => ['required', 'array'],
            ...$kolom,
            'ews_aturan' => ['sometimes', 'array'],
            'ews_aturan.turun' => ['required_with:ews_aturan', 'integer', 'min:1', 'max:50'],
            'ews_aturan.mapel_bawah' => ['required_with:ews_aturan', 'integer', 'min:1', 'max:30'],
            'ews_aturan.alpa' => ['required_with:ews_aturan', 'integer', 'min:1', 'max:60'],
            'nama_inggris_lembaga' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unit = (int) $input['unit_id'];
        $bobot = array_map('intval', array_intersect_key($input['khs_bobot'], array_flip(HitungKhs::KOLOM)));

        if (array_sum($bobot) !== 100) {
            throw ValidationException::withMessages(['khs_bobot' => 'Total bobot KHS harus 100% (sekarang '.array_sum($bobot).'%).']);
        }

        $aktif = KomponenNilai::query()->withoutGlobalScopes()->where('unit_id', $unit)->whereNull('deleted_at')->where('is_aktif', true)->pluck('kode')->all();
        $pemetaan = [];
        $dipakai = [];

        foreach (HitungKhs::KOLOM as $kol) {
            $pemetaan[$kol] = array_values(array_unique(array_map('strval', $input['khs_pemetaan'][$kol] ?? [])));

            foreach ($pemetaan[$kol] as $kode) {
                if (! in_array($kode, $aktif, true)) {
                    throw ValidationException::withMessages(["khs_pemetaan.{$kol}" => "Komponen \"{$kode}\" tidak aktif di unit ini."]);
                }

                if (isset($dipakai[$kode])) {
                    throw ValidationException::withMessages(["khs_pemetaan.{$kol}" => "Komponen \"{$kode}\" sudah dipetakan ke kolom ".HitungKhs::SINGKAT[$dipakai[$kode]].'.']);
                }

                $dipakai[$kode] = $kol;
            }

            if ($kol !== 'nk' && $bobot[$kol] > 0 && $pemetaan[$kol] === []) {
                throw ValidationException::withMessages(["khs_pemetaan.{$kol}" => 'Kolom '.HitungKhs::SINGKAT[$kol].' berbobot tetapi belum dipetakan ke komponen mana pun.']);
            }
        }

        $pengaturan = PengaturanRapor::untukUnit($unit);
        $sebelum = ['khs_bobot' => $pengaturan->khsBobot(), 'khs_pemetaan' => $pengaturan->khsPemetaan(), 'ews_aturan' => $pengaturan->ewsAturan()];
        $pengaturan->khs_bobot = $bobot;
        $pengaturan->khs_pemetaan = $pemetaan;

        if (isset($input['ews_aturan'])) {
            $pengaturan->ews_aturan = array_map('intval', array_intersect_key($input['ews_aturan'], PengaturanRapor::EWS_BAWAAN));
        }

        if (array_key_exists('nama_inggris_lembaga', $input)) {
            $pengaturan->nama_inggris_lembaga = $input['nama_inggris_lembaga'];
        }

        $pengaturan->save();

        $sesudah = ['khs_bobot' => $pengaturan->khsBobot(), 'khs_pemetaan' => $pengaturan->khsPemetaan(), 'ews_aturan' => $pengaturan->ewsAturan()];
        $peringatan = array_values(array_map(fn (string $k): string => "Komponen \"{$k}\" aktif tetapi tidak dipetakan ke KHS: nilainya tidak ikut dihitung.", array_diff($aktif, array_keys($dipakai))));

        return ActionResult::ok(
            data: ['id' => $pengaturan->id, ...$sesudah],
            subject: $pengaturan,
            before: $sebelum,
            after: $sesudah,
            warnings: $peringatan,
            message: 'Bobot KHS & aturan EWS disimpan.',
        );
    }
}
