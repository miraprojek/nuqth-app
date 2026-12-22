<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanKelompok;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPos;
use App\Support\Lisan\RotasiLisan;
use App\Support\Lisan\TataLisan;
use Illuminate\Validation\ValidationException;

/**
 * Susun rotasi Latin square ujian lisan (Tahap 12C-2, D-157): per putra/putri, kelompok × pos menjadi majelis pada
 * slot hari × sesi yang disebar merata, lalu giliran tiap majelis dibuat. Peringatan bila satu majelis melebihi
 * panjang sesi. Menghapus rotasi lama; ditolak bila penilaian sudah berjalan. R1.
 *
 * Input: ujian_event_id.
 */
final class SusunRotasi extends AksiLisan
{
    public function title(): string
    {
        return 'Susun rotasi ujian lisan';
    }

    public function rules(array $input): array
    {
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::eventSusun($input['ujian_event_id']);

        if (TataLisan::sudahMenilai($event->id)) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Penilaian lisan sudah berjalan; rotasi tidak bisa disusun ulang.']);
        }

        $atur = TataLisan::atur($event);
        $pos = UjianLisanPos::query()->where('ujian_event_id', $event->id)->orderBy('urutan')->orderBy('kode')->get()->groupBy(fn (UjianLisanPos $p): string => $p->jk->value);
        $kelompok = UjianLisanKelompok::query()->where('ujian_event_id', $event->id)->orderBy('urutan')->get()->groupBy(fn (UjianLisanKelompok $k): string => $k->jk->value);

        if ($pos->isEmpty() || $kelompok->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Simpan pos dan susun kelompok lebih dulu.']);
        }

        $putaran = $kelompok->keys()->map(fn (string $jk): int => max(count($pos[$jk] ?? []), count($kelompok[$jk])))->max();
        $slot = RotasiLisan::slot($putaran, $atur['hari'], count($atur['slot']));

        if ($slot === null) {
            throw ValidationException::withMessages(['ujian_event_id' => "Rotasi butuh {$putaran} sesi (".((int) ceil($putaran / count($atur['slot'])))
                .' hari × '.count($atur['slot']).' sesi); hanya '.count($atur['hari']).' hari ujian lisan tersedia. Tambah hari atau sesi.']);
        }

        UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->delete();
        $anggota = UjianEventPeserta::query()->where('ujian_event_id', $event->id)->whereNotNull('lisan_kelompok_id')->selectRaw('lisan_kelompok_id, count(*) as n')
            ->groupBy('lisan_kelompok_id')->pluck('n', 'lisan_kelompok_id');
        $peringatan = [];
        $jumlah = 0;

        foreach ($kelompok as $jk => $daftar) {
            if (! isset($pos[$jk])) {
                $peringatan[] = 'Belum ada pos untuk kelompok '.$atur['sebutan'][$jk].'.';

                continue;
            }

            foreach (RotasiLisan::susun(count($pos[$jk]), count($daftar)) as $r) {
                $p = $pos[$jk][$r['pos']];
                $k = $daftar[$r['kelompok']];
                [$mulai, $selesai] = TataLisan::waktu($event, $slot[$r['putaran']]['tanggal'], $slot[$r['putaran']]['sesi_ke']);
                $m = UjianLisanMajelis::query()->create(['ujian_event_id' => $event->id, 'ujian_lisan_pos_id' => $p->id, 'ujian_lisan_kelompok_id' => $k->id,
                    'tanggal' => $slot[$r['putaran']]['tanggal'], 'sesi_ke' => $slot[$r['putaran']]['sesi_ke'], 'mulai' => $mulai, 'selesai' => $selesai]);
                TataLisan::sinkronGiliran($m);
                $jumlah++;
                $butuh = TataLisan::durasi((int) ($anggota[$k->id] ?? 0), $p->per_giliran, $p->menit, $atur['jeda_menit']);

                if ($butuh > $mulai->diffInMinutes($selesai)) {
                    $peringatan["{$p->kode}|{$k->id}"] = "Pos {$p->kode} × {$k->nama} butuh {$butuh} menit, sesi hanya ".(int) $mulai->diffInMinutes($selesai).' menit.';
                }
            }
        }

        return ActionResult::ok(data: ['majelis' => $jumlah, 'putaran' => $putaran], subject: $event, before: [], after: ['majelis' => $jumlah, 'putaran' => $putaran],
            warnings: array_values($peringatan), message: "{$jumlah} majelis disusun dalam {$putaran} putaran.");
    }
}
