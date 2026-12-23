<?php

namespace App\Queries\Alumni;

use App\Enums\JenisIjazah;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\TipeRombel;
use App\Models\Alumni;
use App\Models\AlumniBerkas;
use App\Models\Ijazah;
use App\Models\LaporanKepribadian;
use App\Models\Santri;
use App\Models\Transkrip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Isi Brankas Berkas Digital (Tahap 12D-2): semua dokumen terbit milik satu santri dan/atau satu alumni.
 * Pemanggil wajib mengambil keduanya dari KonteksPortal; alumni historis boleh tanpa santri.
 */
final class BrankasBerkas
{
    /** @return array<string, list<array{judul: string, ket: string, url: string}>> kelompok → dokumen */
    public function untuk(?Santri $santri, ?Alumni $alumni): array
    {
        $ijazah = $this->ijazah($santri, $alumni)->whereNotNull('dokumen_verifikasi_id')
            ->whereHas('verifikasi', fn ($q) => $q->where('status', '!=', StatusDokumenVerifikasi::Dicabut->value))->with(['unit', 'verifikasi'])->get();
        $hasil = [
            'Ijazah' => $ijazah->map(fn (Ijazah $i): array => [
                'judul' => $i->jenis->getLabel().' '.$i->unit->kode, 'ket' => "{$i->serial_no} · {$i->verifikasi->kode}",
                'url' => route('portal.dokumen', [$i->jenis === JenisIjazah::Pondok ? 'ijazah' : 'ijazah-umum', $i->id]),
            ])->values()->all(),
            'Transkrip nilai' => [], 'Rapor & laporan' => [],
            'Berkas lain' => $this->berkas($santri, $alumni)->get()->map(fn (AlumniBerkas $b): array => [
                'judul' => $b->judul, 'ket' => $b->jenis->getLabel().' · '.number_format($b->ukuran / 1024, 0, ',', '.').' KB', 'url' => route('portal.berkas.unduh', $b->id),
            ])->values()->all(),
        ];

        if ($santri !== null) {
            $hasil['Transkrip nilai'] = Transkrip::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('santri_id', $santri->id)->whereNotNull('dokumen_verifikasi_id')
                ->whereHas('verifikasi', fn ($q) => $q->where('status', '!=', StatusDokumenVerifikasi::Dicabut->value))->with(['unit', 'verifikasi'])->get()
                ->map(fn (Transkrip $t): array => ['judul' => 'Transkrip '.($t->jalur === TipeRombel::PondokTmi ? 'Pondok' : $t->unit->kode), 'ket' => "{$t->nomor} · {$t->verifikasi->kode}", 'url' => route('portal.dokumen', ['transkrip', $t->id])])
                ->values()->all();
            $hasil['Rapor & laporan'] = [...$this->rapor($santri), ...LaporanKepribadian::untukPortal($santri->id)->get()->map(fn (LaporanKepribadian $l): array => [
                'judul' => 'Laporan Kepribadian '.$l->unit->kode, 'ket' => "{$l->tahunAjaran->nama} · Semester {$l->semester->value}", 'url' => route('portal.dokumen', ['laporan-kepribadian', $l->id]),
            ])->values()->all()];
        }

        return array_filter($hasil);
    }

    /** @return Builder<Ijazah> ijazah milik santri atau alumni ini, termasuk yang belum diverifikasi */
    public function ijazah(?Santri $santri, ?Alumni $alumni): Builder
    {
        return self::milik(Ijazah::query()->withoutGlobalScopes()->whereNull('deleted_at'), $santri, $alumni);
    }

    /** @return Builder<AlumniBerkas> scan yang bukan bagian Arsip Ijazah (arsip tampil sendiri setelah diverifikasi) */
    public function berkas(?Santri $santri, ?Alumni $alumni): Builder
    {
        return self::milik(AlumniBerkas::query(), $santri, $alumni)
            ->whereNotIn('id', Ijazah::query()->withoutGlobalScopes()->whereNotNull('alumni_berkas_id')->select('alumni_berkas_id'))->latest('id');
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $q
     * @return Builder<T>
     */
    private static function milik(Builder $q, ?Santri $santri, ?Alumni $alumni): Builder
    {
        return $q->where(fn ($w) => $w->whereRaw('1 = 0')
            ->when($santri !== null, fn ($x) => $x->orWhere('santri_id', $santri?->id))
            ->when($alumni !== null, fn ($x) => $x->orWhere('alumni_id', $alumni?->id)));
    }

    /** @return list<array{judul: string, ket: string, url: string}> */
    private function rapor(Santri $santri): array
    {
        $hasil = [];

        foreach (DB::table('rapor as r')->join('tahun_ajaran as ta', 'ta.id', '=', 'r.tahun_ajaran_id')->join('kelas as k', 'k.id', '=', 'r.kelas_id')->join('units as u', 'u.id', '=', 'r.unit_id')
            ->whereNull('r.deleted_at')->where('r.santri_id', $santri->id)->where(fn ($q) => $q->where('r.status', 'terbit')->orWhereNotNull('r.asts_diterbitkan_pada'))
            ->orderByDesc('ta.nama')->orderByDesc('r.semester')->get(['r.id', 'r.semester', 'r.status', 'r.asts_diterbitkan_pada', 'ta.nama as ta', 'k.tipe_rombel', 'u.kode']) as $r) {
            $pondok = $r->tipe_rombel === TipeRombel::PondokTmi->value;
            $terbit = $r->status === 'terbit';

            foreach (array_filter(['rapor' => $terbit ? 'Rapor' : null, 'asts' => $pondok && $r->asts_diterbitkan_pada ? 'ASTS' : null, 'khs' => $pondok && $terbit ? 'KHS' : null, 'profil' => $terbit ? 'Profil perkembangan' : null]) as $jenis => $label) {
                $hasil[] = ['judul' => "{$label} {$r->kode}", 'ket' => "{$r->ta} · Semester {$r->semester}", 'url' => route('portal.dokumen', [$jenis, $r->id])];
            }
        }

        return $hasil;
    }
}
