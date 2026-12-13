<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu pengaturan key/value. Baca lewat App\Support\Settings, ubah lewat Action Sistem\UbahPengaturan.
 *
 * @property int $id
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
