<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\SifatSurat;
use App\Enums\StatusLayanan;
use App\Models\SuratMasuk;
use App\Support\Dokumen\BerkasPrivat;
use App\Support\Keuangan\Penomoran;
use App\Support\Masker;
use Illuminate\Validation\Rule;

/**
 * Registrasi surat masuk dengan nomor agenda otomatis `SM-YYYY-0001`. Berkas pindaian disimpan di disk privat
 * oleh pemanggil (path diteruskan). R1.
 *
 * Input: tanggal_terima, pengirim, perihal, nomor_surat?, tanggal_surat?, sifat?, ringkasan?, berkas?, unit_id?
 */
final class CatatSuratMasuk extends Action
{
    use CakupanUnit;

    /** Pindaian di disk `local`; hanya dibuka lewat rute `surat.masuk`. */
    public const FOLDER = 'surat-masuk';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat surat masuk';
    }

    public function permission(): string
    {
        return 'surat.masuk';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'tanggal_terima' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'pengirim' => ['required', 'string', 'max:191'],
            'perihal' => ['required', 'string', 'max:255'],
            'nomor_surat' => ['nullable', 'string', 'max:100'],
            'tanggal_surat' => ['nullable', 'date_format:Y-m-d'],
            'sifat' => ['nullable', Rule::enum(SifatSurat::class)],
            'klasifikasi' => ['nullable', 'string', 'max:100'],
            'ringkasan' => ['nullable', 'string', 'max:3000'],
            'berkas' => ['nullable', 'string', 'max:255'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public function auditInput(array $input): array
    {
        return ($input['sifat'] ?? null) === SifatSurat::Rahasia->value ? [...$input, ...array_fill_keys(['pengirim', 'perihal', 'nomor_surat', 'ringkasan'], Masker::HIDDEN)] : $input;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        if (isset($input['berkas'])) {
            BerkasPrivat::periksa($input['berkas'], self::FOLDER, kunci: 'berkas');
        }

        $s = SuratMasuk::query()->create([
            ...array_intersect_key($input, array_flip(['tanggal_terima', 'pengirim', 'perihal', 'nomor_surat', 'tanggal_surat', 'klasifikasi', 'ringkasan', 'berkas', 'unit_id'])),
            'nomor_agenda' => Penomoran::berikut('surat_masuk', 'SM-'.substr((string) $input['tanggal_terima'], 0, 4).'-', 4, 'nomor_agenda'),
            'sifat' => $input['sifat'] ?? SifatSurat::Biasa->value, 'status' => StatusLayanan::Baru,
        ]);

        return ActionResult::ok(data: ['id' => $s->id, 'nomor_agenda' => $s->nomor_agenda], subject: $s, before: [],
            after: ['nomor_agenda' => $s->nomor_agenda, ...($s->sifat === SifatSurat::Rahasia ? ['sifat' => 'rahasia'] : ['pengirim' => $s->pengirim, 'perihal' => $s->perihal])], message: "Surat masuk {$s->nomor_agenda} dicatat.");
    }
}
