<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Pemberitahuan (termasuk pengumuman) di lonceng panel yang belum dibaca pengguna ini. */
final class PemberitahuanBelumDibaca extends CheckerDasar
{
    public function key(): string
    {
        return 'pemberitahuan';
    }

    public function title(): string
    {
        return 'Pengumuman & pemberitahuan belum dibaca';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return [];
    }

    public function roles(): array
    {
        return [];
    }

    public function berlakuUntuk(Actor $actor): bool
    {
        return $actor->userId !== null;
    }

    public function pemicu(): array
    {
        return ['komunikasi.pengumuman.', 'sistem.tayangkan_pengumuman_terjadwal', 'sistem.kirim_contoh_notifikasi'];
    }

    public function url(): ?string
    {
        return null;
    }

    public function count(Actor $actor): int
    {
        return DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
            ->where('notifiable_id', $actor->userId)->whereNull('read_at')->count();
    }
}
