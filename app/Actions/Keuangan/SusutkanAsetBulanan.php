<?php

namespace App\Actions\Keuangan;

use App\Accounting\AsetLayanan;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Penyusutan;
use Illuminate\Support\Carbon;

/**
 * Jalankan penyusutan garis lurus semua aset aktif untuk satu bulan (D-086). Idempoten per aset-bulan; dipanggil
 * otomatis oleh jadwal `keuangan:susutkan` tanggal 1 untuk bulan sebelumnya. R2.
 *
 * Input: tahun?, bulan? (bawaan = bulan lalu)
 */
final class SusutkanAsetBulanan extends Action
{
    public function __construct(private readonly AsetLayanan $layanan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Susutkan aset tetap bulanan';
    }

    public function permission(): string
    {
        return 'aset.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'tahun' => ['nullable', 'integer', 'between:2020,2100'],
            'bulan' => ['nullable', 'integer', 'between:1,12'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $lalu = Carbon::today()->startOfMonth()->subMonth();
        $tahun = (int) ($input['tahun'] ?? $lalu->year);
        $bulan = (int) ($input['bulan'] ?? $lalu->month);

        if (Carbon::create($tahun, $bulan, 1)->endOfMonth()->isFuture()) {
            return ActionResult::rejected('Penyusutan hanya untuk bulan yang sudah berakhir.');
        }

        $hasil = $this->layanan->susutkan($tahun, $bulan);

        return ActionResult::ok(
            data: $hasil + ['tahun' => $tahun, 'bulan' => $bulan],
            subject: Penyusutan::query()->where('tahun', $tahun)->where('bulan', $bulan)->latest('id')->first(),
            before: [],
            after: ['periode' => sprintf('%04d-%02d', $tahun, $bulan), 'aset' => $hasil['aset'], 'total' => $hasil['total']],
            message: $hasil['aset'] === 0 ? 'Tidak ada aset yang perlu disusutkan.' : "{$hasil['aset']} aset disusutkan, total ".Rupiah::format($hasil['total']).'.',
        );
    }
}
