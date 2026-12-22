<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianRuangEvent;
use App\Support\Ujian\PenataKursi;
use App\Support\Ujian\TataTulis;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Tempatkan peserta ke ruang & kursi event (D-144) dengan Smart Seating (Tahap 12C-2, D-151). R1.
 * Ruang bertanda L/P manual selalu dihormati. Bila event memisahkan jenis kelamin, ruang yang belum bertanda dibagi
 * otomatis ke L dan P (ditandai `jk_otomatis`). Pola kursi diambil dari pengaturan ujian tulis event.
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

        if ($ulang) {
            $event->peserta()->update(['ruang_id' => null, 'kursi' => null]);
        }

        $penghuni = $event->peserta()->whereNotNull('ruang_id')->with(['santri', 'kelas'])->get()->groupBy('ruang_id');
        $data = fn (UjianEventPeserta $p): array => ['id' => $p->id, 'jk' => $p->santri->jk->value, 'kelas' => $p->kelas_id, 'tingkat' => (int) $p->kelas->tingkat,
            'urut' => "{$p->kelas->nama}|{$p->no_peserta}"];
        $denah = $ruang->map(function (UjianRuangEvent $r) use ($penghuni): array {
            $isi = $penghuni->get($r->ruang_id, collect());
            // Ruang otomatis yang sudah berpenghuni tidak boleh berganti label di tengah jalan.
            $tetap = $r->jk_khusus !== null && (! $r->jk_otomatis || $isi->isNotEmpty());

            return ['id' => $r->ruang_id, 'kolom' => $r->kolom, 'kosong' => array_values(array_diff(range(1, $r->kapasitas()), $isi->pluck('kursi')->all())),
                'jk' => $r->jk_khusus?->value, 'manual' => $tetap];
        })->values()->all();
        $terisi = $penghuni->map(fn (Collection $isi): array => $isi->mapWithKeys(fn (UjianEventPeserta $p): array => [$p->kursi => ['kelas' => $p->kelas_id, 'tingkat' => (int) $p->kelas->tingkat]])->all())->all();
        $antre = $event->peserta()->whereNull('ruang_id')->with(['santri', 'kelas'])->get()->map($data)->values()->all();

        [$pola, $benih] = $this->pola($event);
        $penata = new PenataKursi;
        $label = [];

        if ($event->pisah_jk) {
            $hasil = $penata->tata($denah, $antre, $pola, true, $benih, $terisi);
            $kursi = $hasil['kursi'];
            $sisa = $hasil['sisa'];
            $label = $hasil['jk'];
        } else {
            // Tanpa pisah L/P: ruang bertanda tetap khusus, ruang tanpa tanda dipakai bersama (L dulu, lalu P).
            $kursi = [];
            $sisa = 0;

            foreach (['L', 'P'] as $jk) {
                $kelompok = array_values(array_filter($antre, fn (array $p): bool => $p['jk'] === $jk));
                $ruangKu = array_values(array_filter($denah, fn (array $r): bool => $r['jk'] === null || ($r['manual'] && $r['jk'] === $jk)));
                $hasil = $penata->tata($ruangKu, $kelompok, $pola, false, $benih, $terisi);
                $kursi += $hasil['kursi'];
                $sisa += $hasil['sisa'];

                foreach ($denah as $i => $r) {
                    $denah[$i]['kosong'] = array_values(array_diff($r['kosong'], array_column(array_filter($hasil['kursi'], fn (array $k): bool => $k[0] === $r['id']), 1)));
                }
            }
        }

        foreach ($ruang as $r) {
            $baru = $label[$r->ruang_id] ?? null;

            if ($event->pisah_jk && $baru !== null && ($r->jk_khusus === null || $r->jk_otomatis) && $r->jk_khusus?->value !== $baru) {
                $r->update(['jk_khusus' => $baru, 'jk_otomatis' => true]);
            }
        }

        foreach ($event->peserta()->whereIn('id', array_keys($kursi))->get() as $p) {
            $p->update(['ruang_id' => $kursi[$p->id][0], 'kursi' => $kursi[$p->id][1]]);
        }

        $ditempatkan = count($kursi);

        return ActionResult::ok(
            data: ['ditempatkan' => $ditempatkan, 'belum' => $sisa],
            subject: $event,
            before: [],
            after: ['ditempatkan' => $ditempatkan, 'belum' => $sisa, 'ulang' => $ulang, 'pola' => $pola],
            warnings: $sisa > 0 ? ["{$ditempatkan} peserta ditempatkan; {$sisa} belum kebagian kursi. Tambah ruang atau perbesar denah."] : [],
            message: "{$ditempatkan} peserta ditempatkan.",
        );
    }

    /** @return array{0: string, 1: int} pola kursi & benih acak (dibuat sekali lalu disimpan agar hasilnya bisa diulang) */
    private function pola(UjianEvent $event): array
    {
        $pola = TataTulis::atur($event)['pola_kursi'];
        $tulis = $event->atur('tulis');
        $benih = (int) ($tulis['benih_acak'] ?? 0);

        if ($pola === 'acak' && $benih === 0) {
            $benih = random_int(1, PHP_INT_MAX);
            $pengaturan = $event->pengaturan ?? [];
            $pengaturan['tulis'] = [...$tulis, 'benih_acak' => $benih];
            $event->update(['pengaturan' => $pengaturan]);
        }

        return [$pola, max(1, $benih)];
    }
}
