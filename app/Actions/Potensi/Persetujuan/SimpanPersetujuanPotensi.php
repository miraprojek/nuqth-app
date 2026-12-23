<?php

namespace App\Actions\Potensi\Persetujuan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\CaraPersetujuanPotensi;
use App\Enums\RespondenPotensi;
use App\Models\PotensiHasil;
use App\Models\PotensiPersetujuan;
use App\Models\Santri;
use App\Support\Dokumen\BerkasPrivat;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PengolahHasil;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Catat persetujuan wali untuk asesmen EQ/SQ/IQ/penalaran. Wali menyetujui sendiri di Portal; staf hanya lewat formulir kertas beserta
 * pindaiannya. Cakupan baru digabung dengan yang masih berlaku; mengurangi cakupan hanya lewat pencabutan. R1, tidak pernah oleh agent.
 */
final class SimpanPersetujuanPotensi extends Action
{
    use CakupanUnit;

    public const FOLDER = 'potensi/persetujuan';

    public function __construct(private readonly PengolahHasil $pengolah) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan persetujuan asesmen potensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $santri = self::id($input, 'santri_id');

        return match (CaraPersetujuanPotensi::tryFrom((string) ($input['cara'] ?? ''))) {
            CaraPersetujuanPotensi::Aplikasi => $santri !== null && AksesPotensi::waliDari($actor, $santri),
            default => ! $actor->isAgent() && $actor->can('potensi.persetujuan') && $this->bolehUnitTarget($actor, Santri::class, $santri),
        };
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'cakupan' => ['required', 'array', 'min:1'],
            'cakupan.*' => ['string', 'distinct', Rule::in(array_keys(PersetujuanPotensi::CAKUPAN))],
            'cara' => ['required', Rule::enum(CaraPersetujuanPotensi::class)],
            'bukti_path' => ['nullable', 'string', 'max:255', Rule::requiredIf(($input['cara'] ?? '') === CaraPersetujuanPotensi::FormulirKertas->value)],
            'tanggal' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $cara = CaraPersetujuanPotensi::from($input['cara']);

        if ($cara === CaraPersetujuanPotensi::FormulirKertas) {
            BerkasPrivat::periksa($input['bukti_path'], self::FOLDER, kunci: 'bukti_path');
        }

        $santri = Santri::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($input['santri_id']); // satu baris aktif per santri
        $lama = PersetujuanPotensi::berlaku($santri->id);
        $sebelum = $lama->cakupan ?? [];
        $cakupan = array_values(array_intersect(array_keys(PersetujuanPotensi::CAKUPAN), [...$sebelum, ...$input['cakupan']]));
        $tambahan = array_values(array_diff($cakupan, $sebelum));

        if ($tambahan === []) {
            throw ValidationException::withMessages(['cakupan' => 'Semua pilihan ini sudah disetujui.']);
        }

        $lama?->update(['dicabut_at' => now(), 'alasan_cabut' => 'Diganti persetujuan baru']);
        $baru = PotensiPersetujuan::query()->create([
            'unit_id' => $santri->unit_id, 'santri_id' => $santri->id, 'wali_user_id' => $cara === CaraPersetujuanPotensi::Aplikasi ? $actor->userId : null,
            'cakupan' => $cakupan, 'disetujui' => true, 'cara' => $cara, 'bukti_path' => $input['bukti_path'] ?? null, 'disetujui_at' => $input['tanggal'] ?? now(),
        ]);

        // Hasil yang dulu disembunyikan muncul lagi, jadi QR yang ikut dicabut saat itu diterbitkan ulang.
        $kembali = PotensiHasil::query()->withoutGlobalScope('unit')->where('santri_id', $santri->id)->whereIn('jenis_analisis', $tambahan)->where('responden', RespondenPotensi::Santri->value)
            ->whereHas('verifikasi', fn ($q) => $q->withoutGlobalScopes()->where('alasan_cabut', PersetujuanPotensi::ALASAN_QR))->get();

        foreach ($kembali as $h) {
            $this->pengolah->pasangQr($h, $actor->userId);
        }

        return ActionResult::ok(data: ['persetujuan_id' => $baru->id, 'cakupan' => $cakupan], subject: $baru, before: ['cakupan' => $sebelum], after: ['cakupan' => $cakupan, 'cara' => $cara->value],
            message: 'Persetujuan tersimpan untuk '.implode(', ', array_map(fn (string $c): string => PersetujuanPotensi::CAKUPAN[$c], $tambahan)).'.');
    }
}
