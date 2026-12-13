<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Status satu modul, global (unit_id null) atau khusus unit. Baca lewat App\Support\FeatureFlags.
 *
 * @property int $id
 * @property string $key
 * @property bool $enabled
 * @property int|null $unit_id
 */
class FeatureFlag extends Model
{
    protected $fillable = ['key', 'enabled', 'unit_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'unit_id' => 'integer',
        ];
    }
}
