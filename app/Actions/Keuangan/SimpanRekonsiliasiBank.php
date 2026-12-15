<?php

namespace App\Actions\Keuangan;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\PenyesuaianRekonsiliasi;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Akun;
use App\Models\RekonsiliasiBank;
use App\Queries\Keuangan\SaldoAkun;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Rekonsiliasi bank bulanan (SPEC §6.11): saldo rekening koran vs saldo buku per akhir bulan.
 * Biaya administrasi & jasa giro yang baru diketahui dari rekening koran dijurnal penyesuaian.
 * Selisih = (rek. koran + setoran dalam perjalanan − cek beredar) − (saldo buku − biaya + jasa giro). R2.
 *
 * Input: akun_kas_id, tahun, bulan, saldo_rekening_koran, setoran_dalam_perjalanan?, cek_beredar?, biaya_bank?, pendapatan_bunga?, catatan?
 */
final class SimpanRekonsiliasiBank extends Action
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Simpan rekonsiliasi bank';
    }

    public function permission(): string
    {
        return 'kas.opname';
    }

    public function rules(array $input): array
    {
        return [
            'akun_kas_id' => ['required', 'integer', 'exists:akun,id'],
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'bulan' => ['required', 'integer', 'between:1,12'],
            'saldo_rekening_koran' => ['required', 'integer'],
            'setoran_dalam_perjalanan' => ['nullable', 'integer', 'min:0'],
            'cek_beredar' => ['nullable', 'integer', 'min:0'],
            'biaya_bank' => ['nullable', 'integer', 'min:0'],
            'pendapatan_bunga' => ['nullable', 'integer', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $akun = Akun::query()->findOrFail((int) $input['akun_kas_id']);

        if (! $akun->is_kas_bank || $akun->jenis_kas !== 'bank') {
            throw ValidationException::withMessages(['akun_kas_id' => 'Rekonsiliasi hanya untuk akun bank.']);
        }

        $tahun = (int) $input['tahun'];
        $bulan = (int) $input['bulan'];

        if (RekonsiliasiBank::query()->where('akun_kas_id', $akun->id)->where('tahun', $tahun)->where('bulan', $bulan)->exists()) {
            throw ValidationException::withMessages(['bulan' => 'Rekonsiliasi rekening ini untuk bulan tersebut sudah ada.']);
        }

        $akhir = Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();

        if ($akhir > Carbon::today()->toDateString()) {
            $akhir = Carbon::today()->toDateString();
        }

        $buku = SaldoAkun::saldo($akun, $akhir);
        $biaya = (int) ($input['biaya_bank'] ?? 0);
        $bunga = (int) ($input['pendapatan_bunga'] ?? 0);
        $setoran = (int) ($input['setoran_dalam_perjalanan'] ?? 0);
        $cek = (int) ($input['cek_beredar'] ?? 0);
        $koran = (int) $input['saldo_rekening_koran'];
        $selisih = ($koran + $setoran - $cek) - ($buku - $biaya + $bunga);

        $rekon = RekonsiliasiBank::query()->create([
            'akun_kas_id' => $akun->id, 'tahun' => $tahun, 'bulan' => $bulan, 'tanggal' => $akhir,
            'saldo_rekening_koran' => $koran, 'saldo_buku' => $buku, 'setoran_dalam_perjalanan' => $setoran, 'cek_beredar' => $cek,
            'biaya_bank' => $biaya, 'pendapatan_bunga' => $bunga, 'selisih' => $selisih, 'catatan' => $input['catatan'] ?? null,
        ]);

        $draft = PenyesuaianRekonsiliasi::entri(PetaAkun::muat(), $akhir, $akun->id, $biaya, $bunga, $rekon->id);
        $jurnal = $draft !== null ? $this->poster->posting($draft) : null;

        if ($jurnal !== null) {
            $rekon->forceFill(['jurnal_id' => $jurnal->id])->save();
        }

        return ActionResult::ok(
            data: ['id' => $rekon->id, 'saldo_buku' => $buku, 'selisih' => $selisih, 'jurnal' => $jurnal?->nomor],
            subject: $rekon,
            before: [],
            after: ['akun' => $akun->kode, 'periode' => sprintf('%04d-%02d', $tahun, $bulan), 'saldo_rekening_koran' => $koran, 'saldo_buku' => $buku, 'selisih' => $selisih],
            warnings: $selisih !== 0 ? ['Masih ada selisih tak terjelaskan '.Rupiah::format($selisih).'. Telusuri mutasi rekening koran.'] : [],
            message: $selisih === 0 ? 'Rekonsiliasi cocok.' : 'Rekonsiliasi disimpan dengan selisih '.Rupiah::format($selisih).'.',
        );
    }
}
