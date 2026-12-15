<?php

namespace App\Actions\Keuangan;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\DonasiDiterima;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Dana;
use App\Enums\MetodeBayar;
use App\Enums\StatusDokumen;
use App\Models\Donasi;
use App\Models\KampanyeDonasi;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Catat donasi/infak (D-090). Dana mengikuti kampanye; tanpa kampanye: zakat & wakaf = dengan pembatasan,
 * lainnya sesuai input (bawaan tanpa pembatasan). Jurnal D Kas / K Sumbangan (tanpa/dengan pembatasan). R2.
 *
 * Input: nama_donatur, jumlah, tanggal?, kampanye_donasi_id?, kontak?, anonim?, dana?, jenis?, akun_kas_id?, keterangan?, unit_id?
 */
final class CatatDonasi extends Action
{
    use CakupanUnit;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Catat donasi';
    }

    public function permission(): string
    {
        return 'donasi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'nama_donatur' => ['required', 'string', 'max:150'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'kampanye_donasi_id' => ['nullable', 'integer', 'exists:kampanye_donasi,id'],
            'kontak' => ['nullable', 'string', 'max:60'],
            'anonim' => ['sometimes', 'boolean'],
            'dana' => ['nullable', Rule::enum(Dana::class)],
            'jenis' => ['nullable', Rule::in(['infak', 'sedekah', 'wakaf', 'zakat', 'hibah'])],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kampanye = isset($input['kampanye_donasi_id']) ? KampanyeDonasi::query()->findOrFail((int) $input['kampanye_donasi_id']) : null;
        $jenis = (string) ($input['jenis'] ?? 'infak');
        $dana = $kampanye->dana ?? (in_array($jenis, ['zakat', 'wakaf'], true) ? Dana::DenganPembatasan : (Dana::tryFrom((string) ($input['dana'] ?? '')) ?? Dana::TanpaPembatasan));
        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $jumlah = (int) $input['jumlah'];

        $d = Donasi::query()->create([
            'nomor' => Penomoran::berikut('donasi', 'DN-'.Carbon::parse($tanggal)->format('Ym').'-'),
            'kampanye_donasi_id' => $kampanye?->id, 'unit_id' => $input['unit_id'] ?? null, 'tanggal' => $tanggal,
            'nama_donatur' => trim((string) $input['nama_donatur']), 'kontak' => $input['kontak'] ?? null, 'anonim' => (bool) ($input['anonim'] ?? false),
            'jumlah' => $jumlah, 'dana' => $dana, 'jenis' => $jenis, 'akun_kas_id' => TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Tunai),
            'keterangan' => $input['keterangan'] ?? null, 'status' => StatusDokumen::Diterima,
        ]);
        $jurnal = $this->poster->posting(DonasiDiterima::entri(PetaAkun::muat(), $tanggal, $d->unit_id, $d->akun_kas_id, $jumlah, $dana,
            ucfirst($jenis)." {$d->nomor} — ".($d->anonim ? 'Hamba Allah' : $d->nama_donatur).($kampanye ? " ({$kampanye->nama})" : ''), $d->id));
        $d->forceFill(['jurnal_id' => $jurnal->id])->save();

        return ActionResult::ok(data: ['id' => $d->id, 'nomor' => $d->nomor, 'dana' => $dana->value], subject: $d, before: [],
            after: ['nomor' => $d->nomor, 'jumlah' => $jumlah, 'dana' => $dana->value, 'kampanye' => $kampanye?->kode], message: "Donasi {$d->nomor} ".Rupiah::format($jumlah).' dicatat.');
    }
}
