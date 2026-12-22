<?php

namespace App\Models;

use App\Enums\StatusNaskah;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Naskah soal satu jadwal tulis. Berkas di disk privat, dibuka lewat URL bertanda tangan; kunci PG terenkripsi (Tahap 12C-2, D-151).
 *
 * @property int $id
 * @property int $ujian_tulis_jadwal_id
 * @property int|null $pembuat_id
 * @property int|null $penelaah_id
 * @property Carbon|null $tenggat
 * @property StatusNaskah $status
 * @property int|null $halaman
 * @property list<array{path: string, nama: string, ukuran: int, sha256: string, pada: string, oleh: int|null}>|null $berkas
 * @property list<array{status: string, catatan: string|null, pada: string, oleh: int|null}>|null $riwayat
 * @property array<int|string, string>|null $kunci_pg
 * @property int|null $jumlah_cetak
 * @property Carbon|null $pengingat_pada
 * @property-read UjianTulisJadwal $jadwal
 * @property-read Pegawai|null $pembuat
 * @property-read Pegawai|null $penelaah
 */
class UjianNaskah extends Model
{
    use HasPembuat;

    protected $table = 'ujian_naskah';

    protected $fillable = ['ujian_tulis_jadwal_id', 'pembuat_id', 'penelaah_id', 'tenggat', 'status', 'halaman', 'berkas', 'riwayat', 'kunci_pg', 'jumlah_cetak', 'pengingat_pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tenggat' => 'date',
            'status' => StatusNaskah::class,
            'halaman' => 'integer',
            'berkas' => 'array',
            'riwayat' => 'array',
            'kunci_pg' => 'encrypted:array',
            'jumlah_cetak' => 'integer',
            'pengingat_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianTulisJadwal, $this> */
    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(UjianTulisJadwal::class, 'ujian_tulis_jadwal_id');
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pembuat_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function penelaah(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'penelaah_id')->withoutGlobalScopes()->withTrashed();
    }

    protected $hidden = ['kunci_pg', 'berkas'];

    /** URL unduh bertanda tangan 10 menit untuk versi ke-n (1 = pertama); null bila belum ada berkas. */
    public function urlUnduh(?int $versi = null): ?string
    {
        $versi ??= count($this->berkas ?? []);

        return $versi < 1 ? null : URL::temporarySignedRoute('filament.admin.ujian.naskah', now()->addMinutes(10), ['naskah' => $this->id, 'versi' => $versi]);
    }
}
