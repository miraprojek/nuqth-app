<?php

namespace App\Actions\Potensi\Iq;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiIqEksternal;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PersetujuanPotensi;
use Closure;
use Illuminate\Validation\Rule;

/** BK mencocokkan input dengan PDF asli lalu menulis ringkasan tanpa angka untuk wali kelas. Baru sesudah ini hasilnya masuk profil. */
final class VerifikasiIqEksternal extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Verifikasi hasil IQ dari psikolog';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $unit = PotensiIqEksternal::query()->withoutGlobalScopes()->whereKey(self::id($input, 'iq_id'))->value('unit_id');

        return $actor->isSystem() || ($actor->can('potensi_bk.iq_verifikasi') && AksesPotensi::berperan($actor, 'konselor') && AksesPotensi::bolehIq($actor, $unit));
    }

    public function rules(array $input): array
    {
        return [
            'iq_id' => ['required', 'integer', Rule::exists('potensi_iq_eksternal', 'id')->whereNull('deleted_at')],
            'ringkasan_untuk_wali_kelas' => ['required', 'string', 'min:10', 'max:500', function (string $kolom, mixed $nilai, Closure $gagal): void {
                if (self::memuatAngkaIq((string) $nilai)) {
                    $gagal('Ringkasan ini dibaca wali kelas, jadi tidak boleh memuat angka IQ atau skor. Tuliskan dengan kalimat.');
                }
            }],
        ];
    }

    /** Bilangan 2–3 digit mulai 40, atau kata IQ/skor/nilai yang langsung diikuti angka. "Program 6 tahun" tetap lolos. */
    public static function memuatAngkaIq(string $teks): bool
    {
        preg_match_all('/(?<!\d)\d{2,3}(?!\d)/', $teks, $m);

        return array_filter($m[0], fn (string $n): bool => (int) $n >= 40) !== [] || preg_match('/\b(iq|skor|nilai)\b[^\p{L}\d]*\d/iu', $teks) === 1;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $iq = PotensiIqEksternal::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['iq_id']);
        PersetujuanPotensi::pastikan($iq->santri_id, 'IQ', 'iq_id');
        $before = ['diverifikasi' => $iq->diverifikasi_at !== null, 'ringkasan_untuk_wali_kelas' => $iq->ringkasan_untuk_wali_kelas];
        $iq->update(['ringkasan_untuk_wali_kelas' => trim($input['ringkasan_untuk_wali_kelas']), 'diverifikasi_oleh' => $actor->userId, 'diverifikasi_at' => now()]);

        return ActionResult::ok(data: ['iq_id' => $iq->id], subject: $iq, before: $before, after: ['diverifikasi' => true, 'ringkasan_untuk_wali_kelas' => $iq->ringkasan_untuk_wali_kelas],
            message: 'Hasil psikolog terverifikasi. Susun ulang profil supaya ringkasannya ikut masuk.');
    }
}
