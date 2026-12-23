<?php

namespace App\Actions\Potensi\Iq;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusProfilPotensi;
use App\Models\PotensiIqEksternal;
use App\Models\PotensiProfil;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PersetujuanPotensi;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya jalan membaca angka IQ atau PDF psikolog (§B8, D-196). Setiap pembukaan tercatat sebagai `potensi.iq.view` tanpa isinya.
 * R3: agent tidak pernah boleh memanggilnya. Wali hanya bisa membaca angkanya lewat profil yang disetujui, dan hanya bila pondok menyalakan
 * `potensi.iq_tampil_wali`; PDF psikolog tetap untuk staf berhak.
 */
final class BukaIqEksternal extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function key(): string
    {
        return 'potensi.iq.view';
    }

    public function title(): string
    {
        return 'Buka hasil IQ dari psikolog';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $iq = PotensiIqEksternal::query()->withoutGlobalScopes()->find(self::id($input, 'iq_id'));

        return AksesPotensi::bolehIq($actor, $iq?->unit_id) || ($iq !== null && ! ($input['berkas'] ?? false) && self::bolehWali($actor, $iq));
    }

    private static function bolehWali(Actor $actor, PotensiIqEksternal $iq): bool
    {
        return (bool) app(Settings::class)->get('potensi.iq_tampil_wali') && AksesPotensi::waliDari($actor, $iq->santri_id)
            && PotensiProfil::query()->withoutGlobalScope('unit')->where('iq_eksternal_id', $iq->id)->where('status', StatusProfilPotensi::DisetujuiBk->value)->exists();
    }

    public function rules(array $input): array
    {
        return [
            'iq_id' => ['required', 'integer', Rule::exists('potensi_iq_eksternal', 'id')->whereNull('deleted_at')],
            'berkas' => ['sometimes', 'boolean'],
            'keperluan' => ['sometimes', 'string', 'max:60'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $iq = PotensiIqEksternal::query()->withoutGlobalScope('unit')->findOrFail($input['iq_id']);
        PersetujuanPotensi::pastikan($iq->santri_id, 'IQ', 'iq_id');
        $berkas = null;

        if ($input['berkas'] ?? false) {
            $berkas = Storage::disk('local')->get($iq->lampiran_path);

            if ($berkas === null) {
                throw ValidationException::withMessages(['iq_id' => 'Berkas laporan psikolog tidak ditemukan.']);
            }

            $berkas = Crypt::decryptString($berkas);
        }

        return ActionResult::ok(
            data: ['iq_id' => $iq->id, 'skor' => (int) $iq->skor_iq_enc, 'klasifikasi' => $iq->klasifikasi, 'aspek' => $iq->aspek ?? [], 'rekomendasi' => $iq->rekomendasi_psikolog, 'berkas' => $berkas],
            subject: $iq, before: [], after: ['santri_id' => $iq->santri_id, 'dibuka' => ($input['berkas'] ?? false) ? 'pdf' : 'angka', 'keperluan' => $input['keperluan'] ?? null],
            message: 'Pembukaan data IQ tercatat di audit.',
        );
    }
}
