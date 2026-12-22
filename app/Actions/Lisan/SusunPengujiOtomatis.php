<?php

namespace App\Actions\Lisan;

use App\Actions\Ujian\SusunPengawasOtomatis;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Enums\PeranPenguji;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPenguji;
use App\Models\UjianLisanPos;
use App\Queries\Ujian\PetugasUjian;
use App\Support\Lisan\PembagiPenguji;
use Illuminate\Validation\ValidationException;

/**
 * Isi penguji lisan otomatis (Tahap 12C-2, D-157) untuk setiap pos pada setiap hari rotasinya, sampai batas penguji
 * pos: pengampu mata uji lebih dulu, sesama jenis kelamin, lalu beban terkecil. Penguji yang sudah ada dipertahankan;
 * pos tanpa ketua mendapat ketua dari orang pertama yang dipilih. R1.
 *
 * Input: ujian_event_id.
 */
final class SusunPengujiOtomatis extends AksiLisan
{
    public function title(): string
    {
        return 'Susun penguji lisan otomatis';
    }

    public function rules(array $input): array
    {
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::eventSusun($input['ujian_event_id']);
        $hari = UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->distinct()->get(['ujian_lisan_pos_id', 'tanggal']);

        if ($hari->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Susun rotasi lebih dulu.']);
        }

        $pos = UjianLisanPos::query()->where('ujian_event_id', $event->id)->get()->keyBy('id');
        $ada = UjianLisanPenguji::query()->whereIn('ujian_lisan_pos_id', $pos->keys())->get();
        $kebutuhan = $hari->map(function (UjianLisanMajelis $m) use ($pos, $ada): array {
            $p = $pos[$m->ujian_lisan_pos_id];
            $di = $ada->where('ujian_lisan_pos_id', $p->id)->filter(fn (UjianLisanPenguji $u): bool => $u->tanggal->isSameDay($m->tanggal));

            return ['pos' => $p->id, 'tanggal' => $m->tanggal->toDateString(), 'mapel_id' => $p->mapel_id, 'jk' => $p->jk->value,
                'butuh' => $p->maks_penguji - $di->whereNotNull('santri_id')->count(), 'tetap' => $di->whereNotNull('pegawai_id')->pluck('pegawai_id')->map(intval(...))->values()->all(),
                'berketua' => $di->contains('peran', PeranPenguji::Ketua)];
        })->values()->all();

        $ids = SusunPengawasOtomatis::calon($event);
        $mapel = MapelKelas::query()->withoutGlobalScopes()->whereIn('kelas_id', $event->kelas()->pluck('kelas.id'))->whereNotNull('pegawai_id')
            ->get(['pegawai_id', 'mapel_id'])->groupBy('pegawai_id');
        $calon = Pegawai::query()->withoutGlobalScopes()->whereIn('id', $ids)->get(['id', 'jk'])->mapWithKeys(fn (Pegawai $p): array => [$p->id => [
            'jk' => $p->jk?->value, 'mapel' => ($mapel[$p->id] ?? collect())->pluck('mapel_id')->map(intval(...))->all(),
        ]])->all();
        $sibuk = [];

        foreach ($ada as $u) {
            if ($u->pegawai_id !== null) {
                $sibuk[$u->tanggal->toDateString()][] = $u->pegawai_id;
            }
        }

        // Tugas di event lain/CBT (sumber yang sama dengan Conflict Radar) yang beririsan jam majelis hari itu.
        $jendela = UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->get(['tanggal', 'mulai', 'selesai'])
            ->groupBy(fn (UjianLisanMajelis $m): string => $m->tanggal->toDateString())
            ->map(fn ($d): array => [$d->min('mulai'), $d->max('selesai')]);

        foreach (PetugasUjian::sibuk($event->tanggal_mulai->toDateString(), $event->tanggal_selesai->toDateString()) as $x) {
            $tgl = $x['mulai']->toDateString();
            [$awal, $akhir] = $jendela[$tgl] ?? [null, null];

            if ($x['event_id'] !== $event->id && str_starts_with($x['orang'], 'p') && $awal !== null && $x['mulai'] < $akhir && $x['selesai'] > $awal) {
                $sibuk[$tgl][] = (int) substr($x['orang'], 1);
            }
        }

        $hasil = PembagiPenguji::bagi(array_map(fn (array $k): array => ['pos' => $k['pos'], 'tanggal' => $k['tanggal'], 'mapel_id' => $k['mapel_id'], 'jk' => $k['jk'],
            'butuh' => $k['butuh'] - count($k['tetap']), 'tetap' => []], $kebutuhan), $calon, $sibuk);
        $berketua = collect($kebutuhan)->mapWithKeys(fn (array $k): array => [$k['pos'].'|'.$k['tanggal'] => $k['berketua']])->all();

        foreach ($hasil as $h) {
            $kunci = $h['pos'].'|'.$h['tanggal'];
            UjianLisanPenguji::query()->create(['ujian_lisan_pos_id' => $h['pos'], 'tanggal' => $h['tanggal'], 'pegawai_id' => $h['pegawai_id'],
                'peran' => $berketua[$kunci] ? PeranPenguji::Anggota : PeranPenguji::Ketua]);
            $berketua[$kunci] = true;
        }

        $kurang = array_sum(array_map(fn (array $k): int => max(0, $k['butuh'] - count($k['tetap'])), $kebutuhan)) - count($hasil);

        return ActionResult::ok(data: ['ditambah' => count($hasil), 'kurang' => $kurang], subject: $event, before: [], after: ['ditambah' => count($hasil)],
            warnings: $kurang > 0 ? ["{$kurang} kursi penguji belum terisi: calon kurang. Tambah pegawai atau santri senior secara manual."] : [],
            message: count($hasil).' penguji ditambahkan.');
    }
}
