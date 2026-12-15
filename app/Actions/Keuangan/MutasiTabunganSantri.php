<?php

namespace App\Actions\Keuangan;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\MutasiTabungan;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Enums\StatusDokumen;
use App\Models\Santri;
use App\Models\TabunganMutasi;
use App\Models\TabunganRekening;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Setor/tarik tabungan santri (titipan → Utang Tabungan Santri, D-090). Rekening dibuka otomatis saat setoran
 * pertama. Saldo tidak boleh negatif (dijaga juga oleh CHECK di DB). R2.
 *
 * Input: santri_id, jenis (setor|tarik), jumlah, akun_kas_id?, tanggal?, keterangan?
 */
final class MutasiTabunganSantri extends Action
{
    use CakupanUnit;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Setor/tarik tabungan santri';
    }

    public function permission(): string
    {
        return 'tabungan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'jenis' => ['required', Rule::in(['setor', 'tarik'])],
            'jumlah' => ['required', 'integer', 'min:1000'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $setor = $input['jenis'] === 'setor';
        $jumlah = (int) $input['jumlah'];
        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());

        $rek = TabunganRekening::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->lockForUpdate()->first();

        if ($rek === null) {
            if (! $setor) {
                throw ValidationException::withMessages(['santri_id' => istilah('santri').' belum memiliki tabungan.']);
            }

            $rek = TabunganRekening::query()->create(['nomor' => 'TAB-'.str_pad((string) $santri->id, 6, '0', STR_PAD_LEFT), 'santri_id' => $santri->id,
                'unit_id' => $santri->unit_id, 'saldo' => 0, 'status' => StatusDokumen::Aktif]);
        }

        if (! $setor && $jumlah > $rek->saldo) {
            throw ValidationException::withMessages(['jumlah' => 'Saldo tabungan tidak cukup ('.Rupiah::format($rek->saldo).').']);
        }

        $sebelum = $rek->saldo;
        $setelah = $sebelum + ($setor ? $jumlah : -$jumlah);
        $m = TabunganMutasi::query()->create([
            'nomor' => Penomoran::berikut('tabungan_mutasi', 'TB-'.Carbon::parse($tanggal)->format('Ym').'-', 5),
            'tabungan_rekening_id' => $rek->id, 'tanggal' => $tanggal, 'jenis' => $input['jenis'], 'jumlah' => $jumlah, 'saldo_setelah' => $setelah,
            'akun_kas_id' => TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Tunai), 'keterangan' => $input['keterangan'] ?? null, 'status' => 'aktif',
        ]);
        $jurnal = $this->poster->posting(MutasiTabungan::entri(PetaAkun::muat(), $setor, $tanggal, $rek->unit_id, $m->akun_kas_id, $jumlah,
            ($setor ? 'Setoran' : 'Penarikan')." tabungan {$santri->nama} ({$m->nomor})", $m->id, $santri->id));
        $m->forceFill(['jurnal_id' => $jurnal->id])->save();
        $rek->forceFill(['saldo' => $setelah])->save();

        return ActionResult::ok(data: ['id' => $m->id, 'nomor' => $m->nomor, 'saldo' => $setelah], subject: $m, before: ['saldo' => $sebelum], after: ['saldo' => $setelah],
            message: ($setor ? 'Setoran ' : 'Penarikan ').Rupiah::format($jumlah).'; saldo '.Rupiah::format($setelah).'.');
    }
}
