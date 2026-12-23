<?php

namespace App\Actions\Potensi\Iq;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Impor hasil IQ dari biro: CSV/XLSX dan satu PDF asli per baris (dicocokkan lewat nama berkas). Baris bermasalah dilaporkan tanpa menyebut nilainya. */
final class ImporIqEksternal extends Action
{
    use CakupanUnit, MenyimpanIq;

    public const MAKS_BARIS = 100;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Impor hasil IQ dari biro';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $this->bolehInput($actor, null) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'baris_iq' => ['required', 'array', 'min:1', 'max:'.self::MAKS_BARIS],
            'baris_iq.*' => ['array'],
            'lampiran' => ['required', 'array', 'min:1'], // nama berkas asli => path unggahan
            'lampiran.*' => ['string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $lampiran = array_change_key_case($input['lampiran']);
        $laporan = [];
        $disimpan = 0;

        foreach (array_values($input['baris_iq']) as $i => $b) {
            $nis = trim((string) ($b['nis'] ?? ''));
            $lapor = function (string $status, string $pesan) use (&$laporan, $i, $nis): void {
                $laporan[] = ['baris' => $i + 2, 'nis' => $nis, 'status' => $status, 'pesan' => $pesan];
            };
            $cek = Validator::make($b, self::aturan(), ['skor_iq' => 'Nilai harus bilangan bulat 40 sampai 160.']);
            $santri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('unit_id', $input['unit_id'])->where('nis', $nis)->first();
            $path = $lampiran[mb_strtolower(trim((string) ($b['berkas'] ?? '')))] ?? null;

            if ($cek->fails() || $santri === null || $path === null) {
                $lapor('galat', $cek->fails() ? (string) $cek->errors()->first() : ($santri === null ? 'NIS tidak ditemukan di unit ini.' : 'PDF laporan untuk baris ini belum diunggah.'));

                continue;
            }

            try {
                $this->simpanIq($actor, $santri, $cek->validated(), $path, 'berkas');
                $lapor('valid', 'Tersimpan, menunggu verifikasi BK.');
                $disimpan++;
            } catch (ValidationException $e) {
                $lapor('galat', (string) collect($e->errors())->flatten()->first());
            }
        }

        return ActionResult::ok(data: ['disimpan' => $disimpan, 'laporan' => $laporan], before: [], after: $disimpan > 0 ? ['unit_id' => $input['unit_id'], 'disimpan' => $disimpan, 'baris' => count($laporan)] : [],
            message: "{$disimpan} dari ".count($laporan).' baris sah.');
    }
}
