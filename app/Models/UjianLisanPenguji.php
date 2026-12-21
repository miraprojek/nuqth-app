<?php

namespace App\Models;

use App\Enums\PeranPenguji;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Penguji per pos per hari: pegawai atau santri senior (Tahap 12C-2, D-155).
 *
 * @property int $id
 * @property int $ujian_lisan_pos_id
 * @property Carbon $tanggal
 * @property PeranPenguji $peran
 * @property int|null $pegawai_id
 * @property int|null $santri_id
 * @property list<string>|null $aspek_kode
 * @property Carbon|null $hadir_pada
 * @property-read UjianLisanPos $pos
 * @property-read Pegawai|null $pegawai
 * @property-read Santri|null $santri
 */
class UjianLisanPenguji extends Model
{
    use HasPembuat;

    protected $table = 'ujian_lisan_penguji';

    protected $fillable = ['ujian_lisan_pos_id', 'tanggal', 'peran', 'pegawai_id', 'santri_id', 'aspek_kode', 'hadir_pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'peran' => PeranPenguji::class,
            'aspek_kode' => 'array',
            'hadir_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianLisanPos, $this> */
    public function pos(): BelongsTo
    {
        return $this->belongsTo(UjianLisanPos::class, 'ujian_lisan_pos_id');
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id')->withoutGlobalScopes()->withTrashed();
    }

    public function nama(): string
    {
        return $this->pegawai?->user->name ?? $this->santri->nama ?? '—';
    }
}
