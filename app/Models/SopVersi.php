<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Satu versi isi SOP; versi lama tidak diubah (SPEC §6.9).
 *
 * @property int $id
 * @property int $sop_id
 * @property int $versi
 * @property string $isi
 * @property string|null $berkas
 * @property string|null $catatan_perubahan
 * @property Carbon $berlaku_mulai
 * @property int|null $disahkan_oleh
 * @property int|null $dokumen_resmi_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SopVersi extends Model
{
    use HasPembuat;

    protected $table = 'sop_versi';

    protected $fillable = ['sop_id', 'versi', 'isi', 'berkas', 'catatan_perubahan', 'berlaku_mulai', 'disahkan_oleh', 'dokumen_resmi_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['berlaku_mulai' => 'date', 'versi' => 'integer'];
    }

    /** @return BelongsTo<Sop, $this> */
    public function sop(): BelongsTo
    {
        return $this->belongsTo(Sop::class, 'sop_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pengesah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disahkan_oleh');
    }

    /** @return HasMany<SopKonfirmasi, $this> */
    public function konfirmasi(): HasMany
    {
        return $this->hasMany(SopKonfirmasi::class);
    }
}
