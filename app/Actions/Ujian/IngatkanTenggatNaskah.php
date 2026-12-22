<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusNaskah;
use App\Filament\Pages\NaskahSaya;
use App\Models\UjianNaskah;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Support\Carbon;

/**
 * Pengingat tenggat naskah soal (Tahap 12C-2, D-163): penyusun naskah yang belum dikirim/masih revisi diingatkan
 * H-3, H-1, dan setiap hari setelah lewat tenggat (maks. 7 hari) lewat outbox. Sekali per naskah per hari. Dijalankan
 * penjadwal harian (`ujian:pengingat-naskah`). R1.
 *
 * Input: tanggal? (Y-m-d)
 */
final class IngatkanTenggatNaskah extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ingatkan tenggat naskah ujian';
    }

    public function permission(): string
    {
        return 'notifikasi.kelola';
    }

    public function rules(array $input): array
    {
        return ['tanggal' => ['nullable', 'date_format:Y-m-d']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $hari = Carbon::parse($input['tanggal'] ?? today()->toDateString())->startOfDay();
        $antre = 0;

        $naskah = UjianNaskah::query()->whereIn('status', [StatusNaskah::Belum->value, StatusNaskah::Revisi->value])->whereNotNull('pembuat_id')
            ->whereBetween('tenggat', [$hari->copy()->subDays(7)->toDateString(), $hari->copy()->addDays(3)->toDateString()])
            ->whereHas('jadwal.event', fn ($q) => $q->withoutGlobalScopes()->whereIn('status', ['persiapan', 'berlangsung']))
            ->with(['pembuat.user', 'jadwal.mapel:id,nama', 'jadwal.event:id,nama'])->get();

        foreach ($naskah as $n) {
            $sisa = (int) $hari->diffInDays($n->tenggat, false);
            $user = $n->pembuat?->user;

            if ($user === null || ! $user->isActive() || ! in_array(true, [$sisa === 3, $sisa === 1, $sisa <= 0], true)) {
                continue;
            }

            $kapan = $sisa > 0 ? "tenggat {$sisa} hari lagi ({$n->tenggat->format('d/m')})" : ($sisa === 0 ? 'tenggat hari ini' : 'lewat tenggat '.abs($sisa).' hari');
            $antre += $this->notifikasi->kirim('tugas_ujian', [Penerima::user($user)], [
                'event' => $n->jadwal->event->nama, 'rincian' => "naskah {$n->jadwal->mapel->nama} tingkat {$n->jadwal->tingkat} {$kapan}", 'tautan' => NaskahSaya::getUrl(panel: 'admin'),
            ], ['kunci' => "naskah:{$n->id}:{$hari->toDateString()}", 'prioritas' => $sisa <= 0 ? 'tinggi' : 'normal', 'sumber' => $n]);
            $n->forceFill(['pengingat_pada' => now()])->save();
        }

        return ActionResult::ok(data: ['antre' => $antre], before: [], after: ['pengingat' => $antre, 'tanggal' => $hari->toDateString()],
            message: $antre === 0 ? 'Tidak ada pengingat naskah hari ini.' : "{$antre} pengingat naskah diantrekan.");
    }
}
