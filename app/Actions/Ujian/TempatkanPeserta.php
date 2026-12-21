<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianEventPeserta;
use App\Models\UjianRuangEvent;
use Illuminate\Validation\ValidationException;

/**
 * Tempatkan peserta ke ruang & kursi event secara berurutan (rombel lalu nomor peserta) (D-144). R1. Ruang khusus L/P
 * selalu dihormati; bila event memisahkan jenis kelamin, semua ruang wajib ditandai L atau P.
 *
 * Input: ujian_event_id, ulang? (true = susun ulang semua; bawaan hanya yang belum punya kursi).
 */
final class TempatkanPeserta extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tempatkan peserta ke ruang ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'ulang' => ['sometimes', 'boolean']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        $ulang = (bool) ($input['ulang'] ?? false);
        $ulang ? self::pastikanBisaDisusun($event) : self::pastikanBelumSelesai($event);
        $ruang = $event->ruang()->get();

        if ($ruang->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Tetapkan ruang event lebih dulu.']);
        }

        if ($event->pisah_jk && $ruang->contains(fn (UjianRuangEvent $r): bool => $r->jk_khusus === null)) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Event ini memisahkan L/P: tandai setiap ruang khusus L atau P.']);
        }

        if ($ulang) {
            $event->peserta()->update(['ruang_id' => null, 'kursi' => null]);
        }

        // Kursi kosong per ruang, urut nomor.
        $kosong = [];
        foreach ($ruang as $r) {
            $terisi = $event->peserta()->where('ruang_id', $r->ruang_id)->pluck('kursi')->all();
            $kosong[$r->ruang_id] = array_values(array_diff(range(1, $r->kapasitas()), $terisi));
        }

        $ditempatkan = $sisa = 0;
        $antre = $event->peserta()->whereNull('ruang_id')->with(['santri', 'kelas'])->get()->sortBy(fn (UjianEventPeserta $p): string => "{$p->kelas->nama}|{$p->no_peserta}");

        foreach ($antre as $p) {
            $r = $ruang->first(fn (UjianRuangEvent $r): bool => $kosong[$r->ruang_id] !== [] && ($r->jk_khusus === null || $r->jk_khusus === $p->santri->jk));

            if ($r === null) {
                $sisa++;

                continue;
            }

            $p->update(['ruang_id' => $r->ruang_id, 'kursi' => array_shift($kosong[$r->ruang_id])]);
            $ditempatkan++;
        }

        return ActionResult::ok(
            data: ['ditempatkan' => $ditempatkan, 'belum' => $sisa],
            subject: $event,
            before: [],
            after: ['ditempatkan' => $ditempatkan, 'belum' => $sisa, 'ulang' => $ulang],
            warnings: $sisa > 0 ? ["{$ditempatkan} peserta ditempatkan; {$sisa} belum kebagian kursi. Tambah ruang atau perbesar denah."] : [],
            message: "{$ditempatkan} peserta ditempatkan.",
        );
    }
}
