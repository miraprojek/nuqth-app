<?php

namespace App\Actions\Keuangan;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\AsetLayanan;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Dana;
use App\Enums\JenisPersetujuan;
use App\Enums\MetodeBayar;
use App\Enums\StatusDokumen;
use App\Models\Akun;
use App\Models\AsetTetap;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Catat aset tetap (D-086): perolehan kas/utang dijurnal (≥ ambang → persetujuan), saldo awal tanpa jurnal.
 * Umur & akun aset bawaan per kategori. Penyusutan garis lurus berjalan otomatis tiap bulan. R2.
 *
 * Input: nama, kategori (tanah|bangunan|kendaraan|peralatan), tanggal_perolehan, harga_perolehan, cara_perolehan (kas|utang|saldo_awal),
 *        kode?, akun_aset_id?, unit_id?, lokasi?, nilai_residu?, umur_bulan?, akumulasi_awal?, dana?, akun_kas_id?, vendor_id?
 */
final class CatatAsetTetap extends Action
{
    use CakupanUnit;

    /** kategori => [kode akun aset, umur bawaan (bulan)] */
    public const KATEGORI = [
        'tanah' => ['1501', 0],
        'bangunan' => ['1502', 240],
        'kendaraan' => ['1503', 96],
        'peralatan' => ['1504', 48],
    ];

    public function __construct(private readonly AsetLayanan $layanan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Catat aset tetap';
    }

    public function permission(): string
    {
        return 'aset.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'kategori' => ['required', Rule::in(array_keys(self::KATEGORI))],
            'tanggal_perolehan' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'harga_perolehan' => ['required', 'integer', 'min:1'],
            'cara_perolehan' => ['required', Rule::in(['kas', 'utang', 'saldo_awal'])],
            'kode' => ['nullable', 'string', 'max:30', 'unique:aset_tetap,kode'],
            'akun_aset_id' => ['nullable', 'integer', Rule::exists('akun', 'id')->where('is_header', false)],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lokasi' => ['nullable', 'string', 'max:120'],
            'nilai_residu' => ['nullable', 'integer', 'min:0', 'lt:harga_perolehan'],
            'umur_bulan' => ['nullable', 'integer', 'between:0,600'],
            'akumulasi_awal' => ['nullable', 'integer', 'min:0', 'lte:harga_perolehan'],
            'dana' => ['nullable', Rule::enum(Dana::class)],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'vendor_id' => [($input['cara_perolehan'] ?? null) === 'utang' ? 'required' : 'nullable', 'integer', 'exists:vendor,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        [$kodeAkun, $umur] = self::KATEGORI[(string) $input['kategori']];
        $tgl = Carbon::parse((string) $input['tanggal_perolehan']);
        $cara = (string) $input['cara_perolehan'];
        $harga = (int) $input['harga_perolehan'];

        $aset = AsetTetap::query()->create([
            'kode' => $input['kode'] ?? Penomoran::berikut('aset_tetap', 'AT-'.$tgl->format('Y').'-', 4, 'kode'),
            'nama' => trim((string) $input['nama']), 'kategori' => $input['kategori'],
            'akun_aset_id' => $input['akun_aset_id'] ?? Akun::query()->where('kode', $kodeAkun)->value('id'),
            'unit_id' => $input['unit_id'] ?? null, 'lokasi' => $input['lokasi'] ?? null, 'tanggal_perolehan' => $tgl->toDateString(),
            'harga_perolehan' => $harga, 'nilai_residu' => (int) ($input['nilai_residu'] ?? 0),
            'umur_bulan' => $input['kategori'] === 'tanah' ? 0 : (int) ($input['umur_bulan'] ?? $umur),
            'akumulasi_awal' => $cara === 'saldo_awal' ? (int) ($input['akumulasi_awal'] ?? 0) : 0,
            'dana' => Dana::tryFrom((string) ($input['dana'] ?? '')) ?? Dana::TanpaPembatasan, 'cara_perolehan' => $cara,
            'akun_kas_id' => $cara === 'kas' ? TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Transfer) : null,
            'vendor_id' => $input['vendor_id'] ?? null, 'status' => StatusDokumen::MenungguPersetujuan,
        ]);

        if ($cara !== 'saldo_awal' && AntreanPersetujuan::perluPersetujuan($harga)) {
            $p = AntreanPersetujuan::ajukan(JenisPersetujuan::TransaksiBesar, 'aset_tetap', $aset->id, "Aset {$aset->kode} — {$aset->nama}", $harga,
                ['Aset tetap bertambah '.Rupiah::format($harga).'.', $cara === 'kas' ? 'Kas/bank berkurang.' : 'Utang usaha ke vendor bertambah.'], null);

            return ActionResult::ok(data: ['id' => $aset->id, 'kode' => $aset->kode, 'status' => $aset->status->value, 'persetujuan_id' => $p->id], subject: $aset, before: [],
                after: ['kode' => $aset->kode, 'harga_perolehan' => $harga, 'status' => $aset->status->value], message: "Aset {$aset->kode} diajukan untuk persetujuan.");
        }

        $this->layanan->posting($aset);

        return ActionResult::ok(data: ['id' => $aset->id, 'kode' => $aset->kode, 'status' => $aset->status->value], subject: $aset, before: [],
            after: ['kode' => $aset->kode, 'harga_perolehan' => $harga, 'umur_bulan' => $aset->umur_bulan, 'cara_perolehan' => $cara],
            message: "Aset {$aset->kode} ".Rupiah::format($harga).' dicatat.');
    }
}
