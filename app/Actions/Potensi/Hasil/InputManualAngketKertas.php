<?php

namespace App\Actions\Potensi\Hasil;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLembarPotensi;
use App\Enums\StatusSesiPotensi;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PengolahHasil;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Salin jawaban angket kertas satu santri ke sesi; langsung dihitung. Lembar yang sudah selesai harus direset dulu. R1. */
final class InputManualAngketKertas extends Action
{
    use CakupanUnit;

    public function __construct(private readonly PengolahHasil $pengolah) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Input angket kertas';
    }

    public function permission(): string
    {
        return 'potensi.sesi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, PotensiSesi::class, self::id($input, 'sesi_id'));
    }

    public function rules(array $input): array
    {
        return [
            'sesi_id' => ['required', 'integer', Rule::exists('potensi_sesi', 'id')->whereNull('deleted_at')],
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'jawaban' => ['required', 'array', 'min:1', 'max:500'],
            'tanggal' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $sesi = PotensiSesi::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['sesi_id']);

        if ($sesi->status === StatusSesiPotensi::Draft || ! $sesi->punyaPeserta((int) $input['santri_id'])) {
            throw ValidationException::withMessages(['santri_id' => 'Sesi belum aktif, atau '.istilah('santri').' ini bukan pesertanya.']);
        }

        PersetujuanPotensi::pastikan((int) $input['santri_id'], $sesi->instrumen->jenis_analisis);
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);
        $jawaban = PengolahHasil::bersihkan($sesi->instrumen, $input['jawaban']);

        if ($jawaban === []) {
            throw ValidationException::withMessages(['jawaban' => 'Belum ada jawaban yang sah.']);
        }

        $slot = PotensiLembar::buatSlot($sesi->id, $santri->id, $sesi->responden, null);
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->firstOrNew(['slot' => $slot]);

        if ($lembar->status === StatusLembarPotensi::Selesai) {
            throw ValidationException::withMessages(['santri_id' => 'Angket ini sudah selesai. Reset lembarnya dulu bila ingin mengganti jawaban.']);
        }

        $urutan = $sesi->instrumen->butirPakai()->pluck('kode_butir')->all();
        $waktu = isset($input['tanggal']) ? Carbon::parse($input['tanggal']) : now();
        $lembar->fill([
            'unit_id' => $sesi->unit_id, 'sesi_id' => $sesi->id, 'santri_id' => $santri->id, 'kelas_id' => AksesPotensi::kelasBeku($sesi, $santri), 'responden' => $sesi->responden,
            'jawaban' => $jawaban, 'urutan' => $urutan, 'progres' => (int) floor(count($jawaban) * 100 / max(1, count($urutan))),
            'mulai_at' => null, 'selesai_at' => $waktu, 'durasi_detik' => null, 'status' => StatusLembarPotensi::Selesai, 'sumber' => 'KERTAS', 'device' => null,
        ])->save();
        $hasil = $this->pengolah->simpan($lembar, $actor->userId);

        return ActionResult::ok(data: ['lembar_id' => $lembar->id, 'hasil_id' => $hasil->id], subject: $lembar, before: [], after: ['sumber' => 'KERTAS', 'santri_id' => $santri->id, 'terjawab' => count($jawaban)],
            message: "Angket {$santri->nama} tersimpan dan dihitung.");
    }
}
