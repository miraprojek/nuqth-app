<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Filament\Pages\InputNilai;
use App\Models\MapelKelas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Mapel-kelas semester aktif yang nilainya belum final padahal tenggat `nilai.tenggat_input` sudah lewat.
 * Pengampu melihat mapelnya sendiri; staf kurikulum (nilai.view) melihat semua mapel di unitnya.
 */
final class NilaiLewatTenggat extends CheckerDasar
{
    public function key(): string
    {
        return 'nilai_tenggat';
    }

    public function title(): string
    {
        return 'Nilai belum final melewati tenggat';
    }

    public function severity(): Lampu
    {
        return Lampu::Merah;
    }

    protected function izin(): array
    {
        return ['nilai.input', 'nilai.view'];
    }

    public function roles(): array
    {
        return ['ustadz', 'wali_kelas', 'wakil_kurikulum'];
    }

    public function pemicu(): array
    {
        return ['akademik.nilai.', 'sistem.ubah_pengaturan'];
    }

    public function url(): string
    {
        return InputNilai::getUrl();
    }

    public function count(Actor $actor): int
    {
        $tenggat = (string) pengaturan('nilai.tenggat_input', '');

        if ($tenggat === '' || ! Carbon::hasFormat($tenggat, 'Y-m-d') || ! Carbon::today()->gt(Carbon::createFromFormat('Y-m-d', $tenggat))) {
            return 0;
        }

        $pegawai = $actor->can('nilai.view') ? null : (self::pegawaiId($actor) ?? 0);

        return MapelKelas::query()
            ->when($pegawai !== null, fn ($q) => $q->where('pegawai_id', $pegawai))
            ->whereHas('kelas', fn ($q) => $q->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true)))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('penilaian')
                ->join('kelas', 'kelas.id', '=', 'mapel_kelas.kelas_id')
                ->join('tahun_ajaran', 'tahun_ajaran.id', '=', 'kelas.tahun_ajaran_id')
                ->whereColumn('penilaian.mapel_kelas_id', 'mapel_kelas.id')
                ->whereColumn('penilaian.tahun_ajaran_id', 'tahun_ajaran.id')
                ->whereColumn('penilaian.semester', 'tahun_ajaran.semester_aktif')
                ->where('penilaian.status', 'final'))
            ->count();
    }
}
