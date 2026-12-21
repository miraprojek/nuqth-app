<?php

namespace App\Queries\Cbt;

use App\Enums\StatusPeserta;
use App\Enums\StatusUjian;
use App\Models\Santri;
use App\Models\UjianEventPeserta;
use App\Models\UjianPeserta;
use App\Support\Cbt\JendelaSesi;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ujian CBT mesin baru yang bisa dibuka seorang santri hari ini: lewat kode kartu di /cbt atau akun Portal Santri.
 *
 * @phpstan-type Kartu array{id: int, judul: string, mapel: string, waktu: string, keadaan: string, lencana: string, aksi: string}
 */
final class UjianSantri
{
    /**
     * Peserta yang cocok dengan nomor peserta/NIS + kode akses. Kosong = tidak ada yang cocok (pesan galat dibuat generik).
     *
     * @return list<int>
     */
    public function olehKode(string $identitas, string $kode): array
    {
        [$identitas, $kode] = [trim($identitas), strtoupper(trim($kode))];

        if ($identitas === '' || $kode === '') {
            return [];
        }

        $santri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('nis', $identitas)->pluck('id')
            ->merge(UjianEventPeserta::query()->where('no_peserta', $identitas)->pluck('santri_id'))->unique()->all();

        return array_values($this->hariIni()->whereIn('santri_id', $santri)->with('pesertaEvent')->get()
            ->filter(fn (UjianPeserta $p): bool => hash_equals($p->kodeBerlaku(), $kode))
            ->map(fn (UjianPeserta $p): int => $p->id)->all());
    }

    /** @return list<Kartu> */
    public function milik(int $santriId): array
    {
        return $this->kartu($this->hariIni()->where('santri_id', $santriId));
    }

    /**
     * @param  list<int>  $ids
     * @return list<Kartu>
     */
    public function pilihan(array $ids): array
    {
        return $this->kartu($this->hariIni()->whereIn('id', $ids));
    }

    /** @return Builder<UjianPeserta> jadwal aktif yang berlangsung hari ini atau besok */
    private function hariIni(): Builder
    {
        return UjianPeserta::query()->whereHas('ujian', fn ($q) => $q->withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('bank_soal_id')
            ->where('status', StatusUjian::Terbit->value)->where('selesai', '>=', now()->startOfDay())->where('mulai', '<=', now()->addDay()->endOfDay()));
    }

    /**
     * @param  Builder<UjianPeserta>  $kueri
     * @return list<Kartu>
     */
    private function kartu(Builder $kueri): array
    {
        $hasil = [];

        foreach ($kueri->with('ujian.mapel')->get()->sortBy(fn (UjianPeserta $p): string => (string) $p->ujian->mulai) as $p) {
            $sesi = JendelaSesi::ke($p->ujian, $p->sesi_ke);
            [$keadaan, $lencana, $aksi] = match (true) {
                in_array($p->status, [StatusPeserta::Selesai, StatusPeserta::Dikick], true) => ['Sudah dikumpulkan', 'ok', 'Lihat'],
                $p->status === StatusPeserta::Mengerjakan => ['Sedang dikerjakan', 'warn', 'Lanjutkan'],
                $p->status === StatusPeserta::Dikunci => ['Dikunci pengawas', 'danger', 'Buka'],
                $sesi === null || now()->lt($sesi['mulai']) => ['Belum dimulai', 'info', 'Lihat'],
                now()->gt($sesi['batas_masuk']) => ['Batas masuk lewat', 'netral', 'Lihat'],
                default => ['Bisa dimulai', 'warn', 'Mulai'],
            };
            $hasil[] = [
                'id' => $p->id,
                'judul' => $p->ujian->judul,
                'mapel' => $p->ujian->mapel->nama,
                'waktu' => $sesi === null ? 'Sesi belum ditentukan' : $sesi['mulai']->translatedFormat('l, d M H.i').'–'.$sesi['selesai']->format('H.i'),
                'keadaan' => $keadaan,
                'lencana' => $lencana,
                'aksi' => $aksi,
            ];
        }

        return $hasil;
    }
}
