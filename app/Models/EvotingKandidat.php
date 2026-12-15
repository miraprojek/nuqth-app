<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kandidat e-voting.
 *
 * @property int $id
 * @property int $evoting_id
 * @property int $nomor_urut
 * @property string $nama
 * @property string|null $visi_misi
 * @property int|null $santri_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class EvotingKandidat extends Model
{
    protected $table = 'evoting_kandidat';

    protected $fillable = ['evoting_id', 'nomor_urut', 'nama', 'visi_misi', 'santri_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['nomor_urut' => 'integer'];
    }

    /** @return BelongsTo<Evoting, $this> */
    public function evoting(): BelongsTo
    {
        return $this->belongsTo(Evoting::class, 'evoting_id');
    }
}
