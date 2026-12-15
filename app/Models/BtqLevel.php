<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Jilid/level BTQ (SPEC §6.7). unit_id null = berlaku semua unit.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $kode
 * @property string $nama
 * @property int $urutan
 * @property string|null $keterangan
 * @property bool $is_aktif
 */
class BtqLevel extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'btq_level';

    protected $fillable = ['unit_id', 'kode', 'nama', 'urutan', 'keterangan', 'is_aktif'];

    /** Jilid bawaan (diisi ProductionSeeder bila belum ada). */
    public const BAWAAN = [
        ['kode' => 'J1', 'nama' => 'Jilid 1', 'urutan' => 1],
        ['kode' => 'J2', 'nama' => 'Jilid 2', 'urutan' => 2],
        ['kode' => 'J3', 'nama' => 'Jilid 3', 'urutan' => 3],
        ['kode' => 'J4', 'nama' => 'Jilid 4', 'urutan' => 4],
        ['kode' => 'J5', 'nama' => 'Jilid 5', 'urutan' => 5],
        ['kode' => 'J6', 'nama' => 'Jilid 6', 'urutan' => 6],
        ['kode' => 'QURAN', 'nama' => "Al-Qur'an (tadarus)", 'urutan' => 7],
        ['kode' => 'GHARIB', 'nama' => 'Gharib & tajwid', 'urutan' => 8],
    ];

    protected function casts(): array
    {
        return ['is_aktif' => 'boolean', 'urutan' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }
}
