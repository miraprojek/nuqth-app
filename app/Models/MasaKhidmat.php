<?php

namespace App\Models;

use App\Enums\StatusMasaKhidmat;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Masa khidmat pengurus. `kunci_aktif` unik menjamin satu masa aktif per unit atau pondok (Tahap 12G-1, D-220).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $nama
 * @property Carbon $mulai_at
 * @property Carbon|null $selesai_at
 * @property StatusMasaKhidmat $status
 * @property string|null $kunci_aktif
 */
class MasaKhidmat extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'masa_khidmat';

    protected $fillable = ['unit_id', 'nama', 'mulai_at', 'selesai_at', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mulai_at' => 'date', 'selesai_at' => 'date', 'status' => StatusMasaKhidmat::class];
    }

    protected static function booted(): void
    {
        static::saving(function (MasaKhidmat $m): void {
            $m->kunci_aktif = $m->status === StatusMasaKhidmat::Aktif ? ($m->unit_id === null ? 'pondok' : 'unit-'.$m->unit_id) : null;
        });
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<PenugasanPengurus, $this> */
    public function penugasan(): HasMany
    {
        return $this->hasMany(PenugasanPengurus::class);
    }

    public function penerbit(): string
    {
        return $this->unit->nama ?? 'Pondok';
    }

    public function rentang(): string
    {
        return $this->mulai_at->translatedFormat('j F Y').' – '.($this->selesai_at?->translatedFormat('j F Y') ?? 'belum ditentukan');
    }
}
