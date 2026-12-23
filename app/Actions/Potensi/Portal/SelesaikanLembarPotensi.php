<?php

namespace App\Actions\Potensi\Portal;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLembarPotensi;
use App\Models\PotensiLembar;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PengolahHasil;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Kirim angket: skor, narasi, dan QR selalu dihitung server dari jawaban tersimpan. Panggilan ulang mengembalikan hasil yang sama. R1. */
final class SelesaikanLembarPotensi extends Action
{
    public function __construct(private readonly PengolahHasil $pengolah) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Selesaikan angket potensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return AksesPotensi::bolehLembar($actor, PotensiLembar::query()->withoutGlobalScope('unit')->find(self::id($input, 'lembar_id')));
    }

    public function rules(array $input): array
    {
        return [
            'lembar_id' => ['required', 'integer', Rule::exists('potensi_lembar', 'id')->whereNull('deleted_at')],
            'jawaban' => ['sometimes', 'array', 'max:500'],
            'tetap_kirim' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['lembar_id']);

        if ($lembar->status === StatusLembarPotensi::Selesai) {
            return ActionResult::ok(data: ['lembar_id' => $lembar->id, 'hasil_id' => $lembar->hasil?->id], before: [], after: []);
        }

        if ($lembar->status !== StatusLembarPotensi::Proses || $lembar->sesi->jendela() !== 'BERLANGSUNG') {
            throw ValidationException::withMessages(['lembar_id' => 'Waktu pengisian sudah berakhir atau lembar direset.']);
        }

        PersetujuanPotensi::pastikan($lembar->santri_id, $lembar->sesi->instrumen->jenis_analisis, 'lembar_id');
        $habis = $lembar->habisWaktu(); // jawaban yang datang sesudah tenggat tidak dipakai
        $jawaban = isset($input['jawaban']) && ! $habis ? PengolahHasil::bersihkan($lembar->sesi->instrumen, $input['jawaban']) : $lembar->jawaban;
        $kosong = count($lembar->urutan) - count($jawaban);

        if (! $habis && ($jawaban === [] || ($kosong > 0 && ! ($input['tetap_kirim'] ?? false)))) {
            throw ValidationException::withMessages(['jawaban' => "Masih ada {$kosong} pernyataan yang belum dijawab."]);
        }

        $lembar->update([
            'jawaban' => $jawaban, 'progres' => (int) floor(count($jawaban) * 100 / max(1, count($lembar->urutan))), 'status' => StatusLembarPotensi::Selesai,
            'selesai_at' => now(), 'durasi_detik' => $lembar->mulai_at === null ? null : (int) abs($lembar->mulai_at->diffInSeconds($habis ? $lembar->tenggat() : now())),
        ]);
        $hasil = $this->pengolah->simpan($lembar, $actor->userId);

        return ActionResult::ok(data: ['lembar_id' => $lembar->id, 'hasil_id' => $hasil->id], subject: $lembar, before: ['status' => StatusLembarPotensi::Proses->value],
            after: ['status' => $lembar->status->value, 'terjawab' => count($jawaban), 'durasi_detik' => $lembar->durasi_detik], message: 'Terima kasih, jawaban sudah terkirim.');
    }
}
