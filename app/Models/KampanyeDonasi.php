<?php

namespace App\Models;

use App\Enums\Dana;
use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Kampanye donasi (program/wakaf) dengan target dan klasifikasi dana.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string|null $deskripsi
 * @property int $target
 * @property Dana $dana
 * @property Carbon $mulai
 * @property Carbon|null $selesai
 * @property StatusDokumen $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class KampanyeDonasi extends Model
{
    use HasPembuat;

    protected $table = 'kampanye_donasi';

    protected $fillable = ['kode', 'nama', 'deskripsi', 'target', 'dana', 'mulai', 'selesai', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['target' => 'integer', 'dana' => Dana::class, 'mulai' => 'date', 'selesai' => 'date', 'status' => StatusDokumen::class];
    }

    /** @return HasMany<Donasi, $this> */
    public function donasi(): HasMany
    {
        return $this->hasMany(Donasi::class, 'kampanye_donasi_id');
    }
}
