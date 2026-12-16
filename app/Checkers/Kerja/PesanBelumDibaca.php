<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Filament\Pages\Pesan;
use App\Models\PesanAnggota;

/** Percakapan yang punya pesan baru sejak terakhir dibuka pengguna ini. */
final class PesanBelumDibaca extends CheckerDasar
{
    public function key(): string
    {
        return 'pesan';
    }

    public function title(): string
    {
        return 'Pesan belum dibaca';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['pesan.kirim'];
    }

    public function roles(): array
    {
        return [];
    }

    public function pemicu(): array
    {
        return ['komunikasi.pesan.'];
    }

    public function url(): string
    {
        return Pesan::getUrl();
    }

    public function count(Actor $actor): int
    {
        if ($actor->userId === null) {
            return 0;
        }

        return PesanAnggota::query()->where('pesan_anggota.user_id', $actor->userId)
            ->join('pesan_thread', 'pesan_thread.id', '=', 'pesan_anggota.pesan_thread_id')
            ->where(fn ($q) => $q->whereNull('pesan_anggota.terakhir_dibaca')->orWhereColumn('pesan_thread.terakhir_pada', '>', 'pesan_anggota.terakhir_dibaca'))
            ->whereExists(fn ($q) => $q->from('pesan')->whereColumn('pesan.pesan_thread_id', 'pesan_anggota.pesan_thread_id'))
            ->count();
    }
}
