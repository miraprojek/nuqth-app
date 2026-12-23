<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\ModeNihai;
use App\Enums\SyaratIjazah;
use App\Models\PengaturanIjazah;
use App\Support\Dokumen\BerkasPrivat;
use App\Support\Ijazah\OrnamenIjazah;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Pengaturan ijazah & transkrip per unit (Tahap 12D-2). R1. Ornamen diolah ke A4 dan disimpan privat. */
final class SimpanPengaturanIjazah extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan pengaturan ijazah';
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
            'ornamen_unggah' => ['nullable', 'string', 'max:255'],
            'nomor_sk' => ['sometimes', 'nullable', 'string', 'max:150'],
            'nspp' => ['sometimes', 'nullable', 'string', 'max:30'],
            'nama_arab' => ['sometimes', 'nullable', 'string', 'max:150'],
            'nama_latin' => ['sometimes', 'nullable', 'string', 'max:150'],
            'lokasi_arab' => ['sometimes', 'nullable', 'string', 'max:150'],
            'kota_arab' => ['sometimes', 'nullable', 'string', 'max:80'],
            'redaksi_mengajar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'kode_serial' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9.\/-]+$/'],
            'bobot_rapor' => ['sometimes', 'integer', 'between:0,100'],
            'mode_nihai' => ['sometimes', Rule::enum(ModeNihai::class)],
            'bobot_rapor_nihai' => ['sometimes', 'integer', 'between:0,100'],
            'wajib_nihai' => ['sometimes', 'boolean'],
            'wajib_praktik' => ['sometimes', 'boolean'],
            'skala_hasil' => ['sometimes', Rule::in([10, 100])],
            'syarat' => ['sometimes', 'nullable', 'array'],
            'syarat.*' => [Rule::enum(SyaratIjazah::class)],
            'direktur_nama' => ['sometimes', 'nullable', 'string', 'max:150'],
            'kepala_nama' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unitId = (int) $input['unit_id'];
        $p = PengaturanIjazah::untukUnit($unitId);
        $data = array_intersect_key($input, array_flip(PengaturanIjazah::KOLOM));

        if (filled($input['ornamen_unggah'] ?? null)) {
            $berkas = BerkasPrivat::periksa($input['ornamen_unggah'], OrnamenIjazah::UNGGAHAN, ['image/jpeg', 'image/png'], 15360, 'ornamen_unggah');

            try {
                $data['ornamen_path'] = OrnamenIjazah::simpan(Storage::disk('local')->path($berkas['path']), $unitId);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['ornamen_unggah' => $e->getMessage()]);
            }

            DB::afterCommit(fn () => Storage::disk('local')->delete($berkas['path']));
        }

        [$sebelum, $sesudah] = $this->ubahModel($p, $data);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: $sebelum, after: $sesudah, message: 'Pengaturan ijazah tersimpan.');
    }
}
