<?php

namespace App\Models;

use App\Enums\StatusMasaKhidmat;
use App\Enums\StatusPenugasan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Seorang pegawai memegang satu jabatan dalam satu masa khidmat; rangkap jabatan = beberapa baris, tepat satu utama (Tahap 12G-1, D-220).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int $masa_khidmat_id
 * @property int $struktur_organisasi_id
 * @property int $pegawai_id
 * @property bool $is_utama
 * @property Carbon $mulai_at
 * @property Carbon|null $selesai_at
 * @property StatusPenugasan $status
 * @property string|null $alasan
 * @property int|null $menggantikan_id
 * @property string|null $nomor_sk
 * @property string|null $keterangan
 * @property string|null $kunci_aktif
 * @property string|null $kunci_utama
 * @property-read StrukturOrganisasi $jabatan
 * @property-read Pegawai $pegawai
 * @property-read MasaKhidmat $masa
 */
class PenugasanPengurus extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'penugasan_pengurus';

    protected $fillable = ['unit_id', 'masa_khidmat_id', 'struktur_organisasi_id', 'pegawai_id', 'is_utama', 'mulai_at', 'selesai_at', 'status', 'alasan', 'menggantikan_id', 'nomor_sk', 'keterangan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_utama' => 'boolean', 'mulai_at' => 'date', 'selesai_at' => 'date', 'status' => StatusPenugasan::class];
    }

    protected static function booted(): void
    {
        static::saving(function (PenugasanPengurus $p): void {
            $aktif = $p->status === StatusPenugasan::Aktif;
            $p->kunci_aktif = $aktif ? "{$p->masa_khidmat_id}-{$p->struktur_organisasi_id}-{$p->pegawai_id}" : null;
            $p->kunci_utama = $aktif && $p->is_utama ? "{$p->masa_khidmat_id}-{$p->pegawai_id}" : null;
        });
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /**
     * Penugasan aktif di masa khidmat yang sedang berjalan.
     *
     * @param  Builder<PenugasanPengurus>  $query
     */
    public function scopeBerlaku(Builder $query): void
    {
        $query->where('penugasan_pengurus.status', StatusPenugasan::Aktif->value)
            ->whereIn('masa_khidmat_id', MasaKhidmat::query()->withoutGlobalScope('unit')->where('status', StatusMasaKhidmat::Aktif->value)->select('id'));
    }

    /** @return BelongsTo<MasaKhidmat, $this> */
    public function masa(): BelongsTo
    {
        return $this->belongsTo(MasaKhidmat::class, 'masa_khidmat_id')->withoutGlobalScope('unit');
    }

    /** @return BelongsTo<StrukturOrganisasi, $this> */
    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(StrukturOrganisasi::class, 'struktur_organisasi_id')->withoutGlobalScope('unit')->withTrashed();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScope('unit')->withTrashed();
    }

    /** @return BelongsTo<PenugasanPengurus, $this> */
    public function menggantikan(): BelongsTo
    {
        return $this->belongsTo(PenugasanPengurus::class, 'menggantikan_id')->withoutGlobalScope('unit');
    }
}
