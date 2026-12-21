<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Salinan percobaan CBT yang dihapus admin agar santri mengulang (data nilai tidak pernah hilang).
 *
 * @property int $id
 * @property int $ujian_id
 * @property int $santri_id
 * @property array<string, mixed> $data
 * @property string $alasan
 */
class UjianSesiArsip extends Model
{
    protected $table = 'ujian_sesi_arsip';

    protected $fillable = ['ujian_id', 'santri_id', 'data', 'alasan', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
