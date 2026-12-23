<?php

namespace App\Actions\Potensi\Hasil;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLembarPotensi;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Support\Potensi\PengolahHasil;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Validation\Rule;

/** Hitung ulang skor, narasi, dan QR satu sesi (atau satu rombelnya) setelah instrumen/teks berubah. Skor berubah = kode QR baru, yang lama DIGANTI. R2. */
final class HitungUlangHasilPotensi extends Action
{
    use CakupanUnit;

    public function __construct(private readonly PengolahHasil $pengolah) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hitung ulang hasil potensi';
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
            'kelas_id' => ['nullable', 'integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $sesi = PotensiSesi::query()->withoutGlobalScope('unit')->findOrFail($input['sesi_id']);
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->with(['hasil', 'santri', 'sesi.instrumen'])->where('sesi_id', $sesi->id)->where('status', StatusLembarPotensi::Selesai->value)
            ->when(isset($input['kelas_id']), fn ($q) => $q->where('kelas_id', $input['kelas_id']))->orderBy('id')->get()
            // Tanpa persetujuan berlaku, hasil disembunyikan: jangan diolah atau diterbitkan QR-nya lagi.
            ->filter(fn (PotensiLembar $l): bool => PersetujuanPotensi::aktif($l->santri_id, $sesi->instrumen->jenis_analisis))->values();
        $berubah = 0;

        foreach ($lembar as $l) {
            $lama = $l->hasil?->only(['persen', 'dominan']);
            $baru = $this->pengolah->simpan($l, $actor->userId);
            $berubah += $lama != $baru->fresh()?->only(['persen', 'dominan']) ? 1 : 0;
        }

        // Putaran kedua: narasi memakai rata-rata kelas dari skor yang sudah baru semua.
        foreach ($lembar as $l) {
            $hasil = $l->hasil()->first();

            if ($hasil !== null) {
                $this->pengolah->narasikan($hasil, $l);
            }
        }

        return ActionResult::ok(data: ['dihitung' => $lembar->count(), 'berubah' => $berubah], subject: $sesi, before: [], after: ['dihitung' => $lembar->count(), 'berubah' => $berubah, 'kelas_id' => $input['kelas_id'] ?? null],
            message: "{$lembar->count()} hasil dihitung ulang, {$berubah} berubah.");
    }
}
