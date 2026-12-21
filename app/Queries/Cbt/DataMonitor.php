<?php

namespace App\Queries\Cbt;

use App\Enums\StatusPeserta;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use Illuminate\Database\Eloquent\Builder;

/** Data pemantauan CBT waktu nyata untuk satu jadwal, dibatasi ruang yang boleh dilihat pelaku (AksesPantau). */
final class DataMonitor
{
    /** Layar siswa sinkron tiap 30–40 detik; lewat dari ini dianggap luring. */
    public const LURING = 90;

    /**
     * @param  list<int>|null  $ruang  null = semua ruang
     * @return Builder<UjianPeserta> dengan kolom tambahan `jumlah_soal`
     */
    public function peserta(Ujian $ujian, ?array $ruang): Builder
    {
        return $this->cakupan($ujian, $ruang)->select('ujian_peserta.*')->selectRaw('json_length(urutan_soal_json) as jumlah_soal');
    }

    /**
     * @param  list<int>|null  $ruang
     * @return array{total: int, belum: int, mengerjakan: int, dikunci: int, selesai: int, dikick: int, hadir: int, melanggar: int, luring: int}
     */
    public function ringkas(Ujian $ujian, ?array $ruang): array
    {
        $kueri = $this->cakupan($ujian, $ruang)->toBase()->selectRaw("count(*) as total, sum(hadir_status = 'hadir') as hadir, sum(pelanggaran > 0) as melanggar")
            ->selectRaw('sum(status = ? and sinkron_pada < ?) as luring', [StatusPeserta::Mengerjakan->value, now()->subSeconds(self::LURING)]);

        foreach (['belum', 'mengerjakan', 'dikunci', 'selesai', 'dikick'] as $status) {
            $kueri->selectRaw("sum(status = ?) as {$status}", [$status]);
        }

        $b = $kueri->first();

        return [
            'total' => (int) $b?->total, 'belum' => (int) $b?->belum, 'mengerjakan' => (int) $b?->mengerjakan, 'dikunci' => (int) $b?->dikunci, 'selesai' => (int) $b?->selesai,
            'dikick' => (int) $b?->dikick, 'hadir' => (int) $b?->hadir, 'melanggar' => (int) $b?->melanggar, 'luring' => (int) $b?->luring,
        ];
    }

    /**
     * @param  list<int>|null  $ruang
     * @return Builder<UjianPeserta>
     */
    private function cakupan(Ujian $ujian, ?array $ruang): Builder
    {
        return UjianPeserta::query()->where('ujian_id', $ujian->id)->when($ruang !== null, fn (Builder $q) => $q->whereIn('ruang_id', $ruang ?? []));
    }
}
