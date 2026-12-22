<?php

namespace App\Support\Lisan;

use App\Enums\StatusGiliran;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Support\Ujian\TataTulis;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan & data dasar ujian lisan satu event (Tahap 12C-2, D-157): hari, slot sesi, jeda antargiliran, sebutan
 * L/P, serta sinkron giliran majelis dengan anggota kelompoknya.
 */
final class TataLisan
{
    public const SLOT_BAWAAN = [['mulai' => '07:30', 'selesai' => '11:00'], ['mulai' => '13:30', 'selesai' => '16:00']];

    /** @return array{hari: list<string>, slot: list<array{mulai: string, selesai: string}>, jeda_menit: int, sebutan: array{L: string, P: string}} */
    public static function atur(UjianEvent $event): array
    {
        $a = $event->atur('lisan', ['hari' => [], 'slot' => self::SLOT_BAWAAN, 'jeda_menit' => 2, 'sebutan' => []]);
        $hari = array_values(array_filter(array_map(strval(...), (array) $a['hari']), fn (string $h): bool => $h !== ''));

        return [
            'hari' => $hari ?: TataTulis::hari($event),
            'slot' => array_values((array) $a['slot']) ?: self::SLOT_BAWAAN,
            'jeda_menit' => max(0, (int) $a['jeda_menit']),
            'sebutan' => ['L' => 'Putra', 'P' => 'Putri', ...array_filter((array) $a['sebutan'], is_string(...))],
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function waktu(UjianEvent $event, string $tanggal, int $sesi): array
    {
        $slot = self::atur($event)['slot'][$sesi - 1] ?? self::SLOT_BAWAAN[0];

        return [Carbon::parse("{$tanggal} {$slot['mulai']}"), Carbon::parse("{$tanggal} {$slot['selesai']}")];
    }

    /** Penilaian sudah berjalan di event ini? (kelompok & rotasi tidak boleh disusun ulang) */
    public static function sudahMenilai(int $eventId): bool
    {
        return UjianLisanGiliran::query()->whereHas('majelis', fn ($q) => $q->where('ujian_event_id', $eventId))
            ->where(fn ($q) => $q->where('status', '!=', StatusGiliran::Menunggu->value)->orWhereNotNull('nilai')->orWhereNotNull('kehadiran'))->exists();
    }

    /** Samakan giliran majelis dengan anggota kelompoknya: tambah yang baru, buang yang keluar (masih menunggu). */
    public static function sinkronGiliran(UjianLisanMajelis $majelis): void
    {
        $majelis->loadMissing('pos', 'event');
        $anggota = UjianEventPeserta::query()->where('lisan_kelompok_id', $majelis->ujian_lisan_kelompok_id)->orderBy('lisan_urutan')->orderBy('no_peserta')->pluck('id')->all();
        $ada = UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $majelis->id)->get()->keyBy('ujian_event_peserta_id');

        foreach ($ada as $pid => $g) {
            if (! in_array($pid, $anggota, true)) {
                if ($g->status !== StatusGiliran::Menunggu || $g->nilai !== null) {
                    throw ValidationException::withMessages(['kelompok' => 'Peserta yang sudah dinilai tidak bisa dipindah.']);
                }

                $g->delete();
            }
        }

        $per = max(1, $majelis->pos->per_giliran);
        $langkah = $majelis->pos->menit + self::atur($majelis->event)['jeda_menit'];

        foreach (array_values($anggota) as $i => $pid) {
            $nomor = intdiv($i, $per) + 1;
            $g = $ada[$pid] ?? new UjianLisanGiliran(['ujian_lisan_majelis_id' => $majelis->id, 'ujian_event_peserta_id' => $pid, 'status' => StatusGiliran::Menunggu]);

            if ($g->status === StatusGiliran::Menunggu) {
                $g->fill(['nomor' => $nomor, 'posisi' => $i + 1, 'jam_rencana' => $majelis->mulai->copy()->addMinutes(($nomor - 1) * $langkah)])->save();
            }
        }
    }

    /** Menit yang dibutuhkan satu majelis: giliran × (menit + jeda). */
    public static function durasi(int $anggota, int $perGiliran, int $menit, int $jeda): int
    {
        return (int) ceil($anggota / max(1, $perGiliran)) * ($menit + $jeda);
    }
}
