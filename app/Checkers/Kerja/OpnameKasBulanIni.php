<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Filament\Resources\OpnameKas\OpnameKasResource;
use App\Models\Akun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Akun kas tunai aktif yang belum dibuat opname pada bulan berjalan (sama dengan Papan Kendali Keuangan). */
final class OpnameKasBulanIni extends CheckerDasar
{
    public function key(): string
    {
        return 'opname_kas';
    }

    public function title(): string
    {
        return 'Opname kas bulan ini belum ada';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['kas.opname'];
    }

    public function roles(): array
    {
        return ['bendahara'];
    }

    public function pemicu(): array
    {
        return ['keuangan.catat_opname_kas'];
    }

    public function url(): string
    {
        return OpnameKasResource::getUrl();
    }

    public function count(Actor $actor): int
    {
        $hari = Carbon::today();
        $kas = Akun::query()->where('is_kas_bank', true)->where('jenis_kas', 'tunai')->where('is_aktif', true)->pluck('id');

        if ($kas->isEmpty()) {
            return 0;
        }

        $sudah = DB::table('opname_kas')->whereIn('akun_kas_id', $kas)->where('tahun', $hari->year)->where('bulan', $hari->month)
            ->distinct()->count('akun_kas_id');

        return max(0, $kas->count() - $sudah);
    }
}
