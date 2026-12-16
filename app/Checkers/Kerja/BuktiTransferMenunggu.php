<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Enums\StatusBuktiTransfer;
use App\Filament\Resources\BuktiTransfer\BuktiTransferResource;
use App\Models\BuktiTransfer;
use Illuminate\Database\Eloquent\Builder;

final class BuktiTransferMenunggu extends CheckerKueri
{
    public function key(): string
    {
        return 'bukti_transfer';
    }

    public function title(): string
    {
        return 'Bukti transfer menunggu verifikasi';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['pembayaran.verifikasi'];
    }

    public function roles(): array
    {
        return ['bendahara'];
    }

    public function pemicu(): array
    {
        return ['keuangan.catat_bukti_transfer', 'keuangan.verifikasi_bukti_transfer', 'keuangan.tolak_bukti_transfer'];
    }

    public function url(): string
    {
        return BuktiTransferResource::getUrl();
    }

    /** @return Builder<BuktiTransfer> */
    protected function kueri(Actor $actor): Builder
    {
        return BuktiTransfer::query()->where('status', StatusBuktiTransfer::Menunggu->value);
    }
}
