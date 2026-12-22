<?php

namespace App\Support\Ujian;

use App\Models\UjianAgenda;
use App\Models\UjianEvent;
use App\Models\UjianLisanMajelis;
use App\Models\UjianTulisJadwal;
use Illuminate\Support\Carbon;

/**
 * Kalender iCalendar (RFC 5545) satu event ujian (Tahap 12C-2): jadwal tulis, CBT, sesi lisan per pos, dan timeline
 * persiapan. Hanya nama mapel, waktu, dan ruang; tanpa data peserta.
 */
final class KalenderIcs
{
    public static function untuk(UjianEvent $event): string
    {
        $baris = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//NUQTH APP//Event Ujian//ID', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:'.self::teks($event->nama)];
        $stempel = now()->utc()->format('Ymd\THis\Z');
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'nuqth.local';
        $tambah = function (string $uid, string $judul, string $mulai, string $selesai, ?string $lokasi = null) use (&$baris, $stempel, $host): void {
            array_push($baris, 'BEGIN:VEVENT', "UID:{$uid}@{$host}", "DTSTAMP:{$stempel}", $mulai, $selesai, 'SUMMARY:'.self::teks($judul));

            if ($lokasi !== null && $lokasi !== '') {
                $baris[] = 'LOCATION:'.self::teks($lokasi);
            }

            $baris[] = 'END:VEVENT';
        };
        $waktu = fn (string $kunci, Carbon $t): string => "{$kunci}:".$t->copy()->utc()->format('Ymd\THis\Z');

        foreach (UjianTulisJadwal::query()->where('ujian_event_id', $event->id)->with('mapel')->orderBy('mulai')->get() as $j) {
            $tambah("tulis-{$j->id}", "Ujian tulis {$j->mapel->nama} · tingkat {$j->tingkat}", $waktu('DTSTART', $j->mulai), $waktu('DTEND', $j->selesai));
        }

        foreach ($event->jadwalCbt()->with('mapel')->get() as $u) {
            if ($u->mulai !== null) {
                $tambah("cbt-{$u->id}", "CBT {$u->judul}", $waktu('DTSTART', $u->mulai), $waktu('DTEND', $u->selesai ?? $u->mulai->copy()->addMinutes($u->durasi_menit)));
            }
        }

        // Satu entri per pos × sesi (bukan per kelompok) agar kalender tidak penuh.
        $majelis = UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->with(['pos.mapel', 'pos.ruang'])->orderBy('mulai')->get()
            ->unique(fn (UjianLisanMajelis $m): string => "{$m->ujian_lisan_pos_id}|{$m->tanggal->toDateString()}|{$m->sesi_ke}");

        foreach ($majelis as $m) {
            $tambah("lisan-{$m->id}", "Ujian lisan {$m->pos->kode} {$m->pos->mapel->nama}", $waktu('DTSTART', $m->mulai), $waktu('DTEND', $m->selesai), $m->pos->ruang?->nama);
        }

        foreach (UjianAgenda::query()->where('ujian_event_id', $event->id)->orderBy('mulai')->get() as $a) {
            $tambah("agenda-{$a->id}", "Persiapan: {$a->judul}", 'DTSTART;VALUE=DATE:'.$a->mulai->format('Ymd'), 'DTEND;VALUE=DATE:'.$a->selesai->copy()->addDay()->format('Ymd'));
        }

        $baris[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::lipat(...), $baris))."\r\n";
    }

    /** Escape teks RFC 5545 §3.3.11. */
    private static function teks(string $s): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $s);
    }

    /** Baris > 75 oktet dilipat dengan CRLF + spasi, tanpa memotong karakter UTF-8. */
    private static function lipat(string $baris): string
    {
        $hasil = '';
        $panjang = 0;

        foreach (mb_str_split($baris) as $c) {
            if ($panjang + strlen($c) > 75) {
                $hasil .= "\r\n ";
                $panjang = 1;
            }

            $hasil .= $c;
            $panjang += strlen($c);
        }

        return $hasil;
    }
}
