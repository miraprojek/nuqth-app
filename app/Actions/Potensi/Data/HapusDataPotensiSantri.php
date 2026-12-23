<?php

namespace App\Actions\Potensi\Data;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Potensi\Cetak\ProsesCetakPotensi;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiCetak;
use App\Models\PotensiHasil;
use App\Models\PotensiIqEksternal;
use App\Models\PotensiLembar;
use App\Models\PotensiPersetujuan;
use App\Models\PotensiProfil;
use App\Models\Santri;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Hapus semua data potensi satu santri atas permintaan wali: soft delete (D-195). Data hilang dari aplikasi dan QR-nya dicabut,
 * tetapi isinya masih ada di basis data, jadi ini belum memenuhi hak pemusnahan UU PDP sepenuhnya.
 */
final class HapusDataPotensiSantri extends Action
{
    use CakupanUnit;

    private const ALASAN = 'Data potensi dihapus atas permintaan';

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus data potensi santri';
    }

    public function permission(): string
    {
        return 'potensi_bk.data_hapus';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ! $actor->isAgent() && parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'alasan' => ['required', 'string', 'min:10', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($input['santri_id']);
        $id = $santri->id;
        $hasil = PotensiHasil::query()->withoutGlobalScope('unit')->where('santri_id', $id)->get();
        // KM ikut disebut: tidak butuh persetujuan, tetapi datanya juga dihapus dan bisa ada di Laporan Kepribadian terbit.
        PersetujuanPotensi::tarik($id, ['KM', ...array_keys(PersetujuanPotensi::CAKUPAN)], $actor->userId, self::ALASAN);
        PersetujuanPotensi::cabutQr([...$hasil->pluck('dokumen_verifikasi_id')->filter()->all(), ...PotensiProfil::query()->withoutGlobalScope('unit')->where('santri_id', $id)->pluck('dokumen_verifikasi_id')->filter()->all()], $actor->userId, self::ALASAN);
        PotensiPersetujuan::query()->withoutGlobalScope('unit')->berlaku()->where('santri_id', $id)->update(['dicabut_at' => now(), 'alasan_cabut' => self::ALASAN]);

        // Cetak massal kelas memuat laporan santri ini; berkasnya dibuang dan bisa dibuat lagi tanpa dia.
        $cetak = PotensiCetak::query()->withoutGlobalScope('unit')->whereIn('sesi_id', $hasil->pluck('sesi_id'))->whereNotNull('path')->get();
        $berkas = $cetak->pluck('path')->all();
        $cetak->each(fn (PotensiCetak $c) => $c->update(['path' => null]));
        DB::afterCommit(fn () => Storage::disk(ProsesCetakPotensi::DISK)->delete($berkas));

        PotensiLembar::query()->withoutGlobalScope('unit')->where('santri_id', $id)->update(['slot' => null]);
        $jumlah = [];

        foreach (['lembar' => PotensiLembar::class, 'hasil' => PotensiHasil::class, 'profil' => PotensiProfil::class, 'iq' => PotensiIqEksternal::class] as $k => $model) {
            $jumlah[$k] = $model::query()->withoutGlobalScope('unit')->where('santri_id', $id)->delete();
        }

        return ActionResult::ok(data: $jumlah, subject: $santri, before: $jumlah, after: ['lembar' => 0, 'hasil' => 0, 'profil' => 0, 'iq' => 0, 'alasan' => $input['alasan']],
            message: "Data potensi {$santri->nama} dihapus dari aplikasi.");
    }
}
