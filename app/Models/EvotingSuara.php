<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kotak suara: tanpa identitas & tanpa waktu (anti-korelasi).
 *
 * @property string $id UUID v4 acak (bukan berurutan; D-098)
 * @property int $evoting_id
 * @property int $evoting_kandidat_id
 * @property string $pemilih_hash
 */
class EvotingSuara extends Model
{
    protected $table = 'evoting_suara';

    protected $fillable = ['id', 'evoting_id', 'evoting_kandidat_id', 'pemilih_hash'];

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';
}
